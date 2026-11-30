<?php

namespace App\Services\Channels\Matchers;

use App\Enums\InboxIntent;
use App\Services\Channels\Contracts\IntentMatcherInterface;

class PriceIntentMatcher implements IntentMatcherInterface
{
    /**
     * @var list<string>
     */
    private const CUES = [
        'price', 'prize', 'pris', 'prce', 'prate', 'rate',
        'dam', 'damm', 'damkoto', 'kotodam', 'koto tk', 'kototk', 'kototaka',
        'howmuch', 'hmuch', 'pricekoto', 'prizkoto', 'prizekoto',
        'etakoto', 'eitakoto', 'eidakoto', 'eitakoto', 'idakoto',
        'দাম', 'কত', 'কতো', 'টাকা', 'মূল্য', 'দামকত', 'দামকতো',
        'এটাকত', 'এটাকতো', 'এইটাকত', 'এইটাকতো', 'এইডাকত', 'এটারদাম',
    ];

    public function intent(): string
    {
        return InboxIntent::Price->value;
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
