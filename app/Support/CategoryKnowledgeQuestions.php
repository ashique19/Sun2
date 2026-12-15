<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

class CategoryKnowledgeQuestions
{
    public const SETTING_KEY = 'category_knowledge_questions';

    /**
     * @return list<array{id: string, question: string}>
     */
    public static function defaults(): array
    {
        return [
            ['id' => 'color_guarantee', 'question' => 'কালার গ্যারান্টি আছে?'],
            ['id' => 'size_fit', 'question' => 'সাইজ কেমন হবে?'],
            ['id' => 'earring_included', 'question' => 'কানের দুল সহ নাকি?'],
            ['id' => 'material', 'question' => 'ম্যাটেরিয়াল কী?'],
            ['id' => 'water_care', 'question' => 'পানি/পারফিউম লাগলে নষ্ট হবে?'],
        ];
    }

    /**
     * @return list<array{id: string, question: string}>
     */
    public static function all(): array
    {
        $raw = Setting::getValue(self::SETTING_KEY);
        if (! is_string($raw) || trim($raw) === '') {
            return self::defaults();
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return self::defaults();
        }

        $items = [];
        foreach ($decoded as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = trim((string) ($row['id'] ?? ''));
            $question = trim((string) ($row['question'] ?? ''));
            if ($id !== '' && $question !== '') {
                $items[] = ['id' => $id, 'question' => $question];
            }
        }

        return $items !== [] ? $items : self::defaults();
    }

    /**
     * @return array{id: string, question: string}
     */
    public static function add(string $question): array
    {
        $question = trim($question);
        $items = self::all();

        foreach ($items as $item) {
            if (mb_strtolower($item['question'], 'UTF-8') === mb_strtolower($question, 'UTF-8')) {
                return $item;
            }
        }

        $entry = [
            'id' => 'q_'.Str::lower(Str::random(8)),
            'question' => $question,
        ];
        $items[] = $entry;

        Setting::putValue(self::SETTING_KEY, json_encode(array_values($items), JSON_UNESCAPED_UNICODE), 'inbox');

        return $entry;
    }

    public static function delete(string $id): void
    {
        $items = array_values(array_filter(
            self::all(),
            static fn (array $item): bool => $item['id'] !== $id,
        ));

        Setting::putValue(self::SETTING_KEY, json_encode($items, JSON_UNESCAPED_UNICODE), 'inbox');
    }

    /**
     * Parse stored `categories.ai_reply_notes` into a question_id => answer map.
     *
     * @return array<string, string>
     */
    public static function parseAnswers(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['qa']) && is_array($decoded['qa'])) {
            $map = [];
            foreach ($decoded['qa'] as $qid => $answer) {
                $qid = trim((string) $qid);
                $answer = trim((string) $answer);
                if ($qid !== '' && $answer !== '') {
                    $map[$qid] = $answer;
                }
            }

            return $map;
        }

        return [];
    }

    /**
     * @param  array<string, string>  $answers
     */
    public static function encodeAnswers(array $answers): ?string
    {
        $clean = [];
        foreach ($answers as $qid => $answer) {
            $qid = trim((string) $qid);
            $answer = trim((string) $answer);
            if ($qid !== '' && $answer !== '') {
                $clean[$qid] = $answer;
            }
        }

        if ($clean === []) {
            return null;
        }

        return json_encode(['qa' => $clean], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Return answer strings for Inbox 1-tap chips (supports both new Q&A JSON and legacy bullet lines).
     *
     * @return list<string>
     */
    public static function bulletsForInbox(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }

        $qa = self::parseAnswers($raw);
        if ($qa !== []) {
            return array_values($qa);
        }

        return array_values(array_filter(array_map(
            static fn (string $line): string => trim(ltrim(trim($line), '-•* ')),
            preg_split('/\r\n|\r|\n/', $raw) ?: [],
        )));
    }

    /**
     * Merge Category Q&A with Primary Material Q&A (Material overrides Category for the same question).
     *
     * @return list<string>
     */
    public static function mergedBulletsForInbox(?string $categoryRaw, ?string $materialRaw): array
    {
        $catQa = self::parseAnswers($categoryRaw);
        $matQa = self::parseAnswers($materialRaw);

        if ($catQa !== [] || $matQa !== []) {
            $merged = array_merge($catQa, $matQa);

            return array_values($merged);
        }

        return array_values(array_unique(array_merge(
            self::bulletsForInbox($categoryRaw),
            self::bulletsForInbox($materialRaw),
        )));
    }
}
