<?php

namespace App\Services\Channels\Matchers;

use App\Enums\InboxIntent;
use App\Services\Channels\Contracts\IntentMatcherInterface;

class DeliveryIntentMatcher implements IntentMatcherInterface
{
    /**
     * @var list<string>
     */
    private const CUES = [
        'delivery', 'delivary', 'dilevary', 'dilevery', 'delivry', 'delevery',
        'deliverytime', 'koto din', 'kotodin', 'kotosomoy', 'kobe pabo', 'kobepabo',
        'kobe', 'pouchabe', 'reach',
        'কবে', 'পাবো', 'পাব', 'কতদিন', 'কতদিনে', 'কয়দিন', 'কয়দিন', 'কয়দিনে', 'কয়দিনে', 'সময়', 'সময়',
        'পৌঁছাবে', 'পৌছাবে', 'ডেলিভারি', 'ডেলিভারী', 'ডেলিবারি', 'কবেপাবো', 'কবেপাব',
    ];

    public function intent(): string
    {
        return InboxIntent::Delivery->value;
    }

    public function cues(): array
    {
        return self::CUES;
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

        return false;
    }

    private function compact(string $value): string
    {
        $lower = mb_strtolower(trim($value));

        return (string) preg_replace('/[\s\p{P}\p{S}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $lower);
    }
}
