<?php

namespace App\Services\Channels\Matchers;

use App\Enums\InboxIntent;
use App\Services\Channels\Contracts\IntentMatcherInterface;
use App\Services\Channels\Text\BanglishNormalizer;

class ColorGuaranteeIntentMatcher implements IntentMatcherInterface
{
    /**
     * @var list<string>
     */
    private const CUES = [
        'কালারগ্যারান্টি', 'কালারগ্যারেন্টি',
        'colorguarantee', 'colourguarantee',
        'colorgaranty', 'colourgaranty',
        'kalarguarantee', 'kalargarranty',
    ];

    public const COLOR_GUARANTEE_LABEL = 'কালার গ্যারান্টি';

    public function intent(): string
    {
        return InboxIntent::ColorGuarantee->value;
    }

    public function cues(): array
    {
        return array_merge(self::CUES, [self::COLOR_GUARANTEE_LABEL]);
    }

    public function matches(string $text): bool
    {
        $compact = $this->compact($text);
        if ($compact === '') {
            return false;
        }

        foreach (self::CUES as $cue) {
            $needle = $this->compact($cue);
            if ($needle !== '' && str_contains($compact, $needle)) {
                return true;
            }
        }

        $labelNeedle = $this->compact(self::COLOR_GUARANTEE_LABEL);

        if ($labelNeedle !== '' && str_contains($compact, $labelNeedle)) {
            return true;
        }

        $normalizer = app(BanglishNormalizer::class);

        return $normalizer->fuzzyContainsKeyword($text, ['color', 'colour', 'kalar'])
            && $normalizer->fuzzyContainsKeyword($text, ['guarantee', 'warranty']);
    }

    private function compact(string $value): string
    {
        $lower = mb_strtolower(trim($value));

        return (string) preg_replace('/[\s\p{P}\p{S}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $lower);
    }
}
