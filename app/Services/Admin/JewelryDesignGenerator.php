<?php

namespace App\Services\Admin;

use App\Models\Material;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

class JewelryDesignGenerator
{
    public function __construct(private readonly GeminiClient $gemini) {}

    /**
     * Generate a handmade jewellery design concept (recipe, BOM, cost estimate, and studio mockup image).
     *
     * @param  Collection<int, Material>  $materials
     * @return array<string, mixed>
     */
    public function generate(
        Collection $materials,
        string $jewelleryType,
        string $style,
        string $extraMaterials = '',
        ?string $referencePhotoBase64 = null,
        ?string $referencePhotoMime = null,
    ): array {
        if ($materials->isEmpty() && trim($extraMaterials) === '' && $referencePhotoBase64 === null) {
            throw new RuntimeException('Please select at least one material, type extra materials, or upload a material photo.');
        }

        $materialLines = $materials->map(function (Material $m): string {
            $unit = $m->unit ?: 'pcs';

            return "- [ID:{$m->id}] {$m->name} (unit: {$unit}, cost: ৳{$m->unit_cost})";
        })->implode("\n");

        $systemPrompt = <<<'PROMPT'
You are a senior handmade jewellery designer for Sundoritoma (সুন্দরিতমা), a Bangladeshi artisan jewellery brand specializing in brass, German silver, oxidized metal, pearls, beads, kundan, and traditional-meets-modern Bengali jewellery.

Design a REALISTIC, CRAFTABLE handmade jewellery piece using ONLY the provided materials (plus standard basic findings like jump rings, wire, or thread if needed). Do NOT invent exotic gemstones or factory-cast parts that cannot be hand-assembled by a local artisan.

Return ONLY valid JSON with this exact schema:
{
  "title": "Short catchy design name (e.g. Antique Brass Pearl Jhumka)",
  "concept_summary": "1-2 sentences describing the look, balance, and why customers will love it.",
  "assembly_steps": [
    "Step 1: ...",
    "Step 2: ...",
    "Step 3: ...",
    "Step 4: ..."
  ],
  "bom": [
    {
      "material_id": 12,
      "material_name": "Brass Jhumka Cap",
      "quantity": 2,
      "unit": "pcs",
      "note": "Main bell body for left and right earrings"
    }
  ],
  "image_prompt": "Detailed photorealistic studio product photography prompt of this exact finished handmade jewellery piece laid flat on a warm ivory linen surface, soft natural daylight, sharp macro focus showing every bead, metal texture, and drop clearly, no text, no watermark, no hands."
}

Rules:
- Use exact material_id from the provided list when referencing inventory materials (use null for any extra/ad-hoc materials).
- Keep assembly_steps practical and concise (4 to 6 steps) so an artisan can follow them easily.
- Ensure image_prompt describes the exact materials and colors chosen so the generated visual matches the BOM.
PROMPT;

        $userText = "Jewellery Type: {$jewelleryType}\nStyle / Vibe: {$style}\n\n";
        if ($materialLines !== '') {
            $userText .= "Selected Inventory Materials:\n{$materialLines}\n\n";
        }
        if (trim($extraMaterials) !== '') {
            $userText .= 'Additional Materials / Notes: '.trim($extraMaterials)."\n\n";
        }
        if ($referencePhotoBase64 !== null) {
            $userText .= "A photo of the available raw materials is attached. Incorporate the visible components naturally into the design.\n";
        }

        $parts = [['text' => $userText]];
        if ($referencePhotoBase64 !== null && $referencePhotoMime !== null) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $referencePhotoMime,
                    'data' => $referencePhotoBase64,
                ],
            ];
        }

        $recipe = $this->gemini->generateJsonFromParts($systemPrompt, $parts, [
            'temperature' => 0.85,
        ]);

        // Calculate estimated material cost from real inventory unit costs.
        $materialsById = $materials->keyBy('id');
        $bom = [];
        $estimatedCost = 0.0;

        foreach ((array) ($recipe['bom'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $matId = isset($row['material_id']) && is_numeric($row['material_id']) ? (int) $row['material_id'] : null;
            $qty = max(0.0, (float) ($row['quantity'] ?? 1));
            $mat = $matId !== null ? $materialsById->get($matId) : null;
            $unitCost = $mat ? (float) $mat->unit_cost : 0.0;
            $lineCost = round($qty * $unitCost, 2);
            $estimatedCost += $lineCost;

            $bom[] = [
                'material_id' => $mat?->id,
                'material_name' => (string) ($row['material_name'] ?? $mat?->name ?? 'Material'),
                'quantity' => $qty,
                'unit' => (string) ($row['unit'] ?? $mat?->unit ?? 'pcs'),
                'unit_cost' => $unitCost,
                'line_cost' => $lineCost,
                'note' => (string) ($row['note'] ?? ''),
            ];
        }

        // Generate visual mockup image.
        $imagePrompt = trim((string) ($recipe['image_prompt'] ?? ''));
        if ($imagePrompt === '') {
            $imagePrompt = "Photorealistic studio macro photo of a handmade {$style} {$jewelleryType} made with the provided materials, laid flat on a warm cream linen surface, soft natural daylight, no text, no watermark.";
        }

        $imageParts = [['text' => $imagePrompt]];
        if ($referencePhotoBase64 !== null && $referencePhotoMime !== null) {
            $imageParts[] = [
                'inline_data' => [
                    'mime_type' => $referencePhotoMime,
                    'data' => $referencePhotoBase64,
                ],
            ];
        }

        $imageResult = $this->gemini->generateImage($imageParts);
        $savedPath = $this->saveGeneratedImage($imageResult['base64'], $imageResult['mime']);

        return [
            'title' => trim((string) ($recipe['title'] ?? "{$style} {$jewelleryType}")),
            'concept_summary' => trim((string) ($recipe['concept_summary'] ?? '')),
            'assembly_steps' => array_values(array_filter(array_map('strval', (array) ($recipe['assembly_steps'] ?? [])))),
            'bom' => $bom,
            'estimated_cost' => round($estimatedCost, 2),
            'image_path' => $savedPath,
            'image_url' => asset('img/'.$savedPath),
            'jewellery_type' => $jewelleryType,
            'style' => $style,
        ];
    }

    private function saveGeneratedImage(string $base64, string $mime): string
    {
        $ext = match ($mime) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        $bytes = base64_decode($base64, true);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('Gemini returned empty image bytes.');
        }

        $dir = public_path('img/design-studio');
        File::ensureDirectoryExists($dir);

        $filename = 'design-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.'.$ext;
        File::put($dir.DIRECTORY_SEPARATOR.$filename, $bytes);

        return 'design-studio/'.$filename;
    }
}
