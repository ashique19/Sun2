<?php

namespace App\Services\Channels\Matchers;

use App\Enums\InboxIntent;
use App\Services\Channels\Contracts\IntentMatcherInterface;

class GreetingIntentMatcher implements IntentMatcherInterface
{
    /**
     * @var list<string>
     */
    private const CUES = [
        'hi', 'hii', 'hiii', 'hiiii',
        'hello', 'helo', 'hellow', 'hey',
        'hlw', 'hlo', 'hy',
    ];

    public function intent(): string
    {
        return InboxIntent::Greeting->value;
    }

    public function cues(): array
    {
        return self::CUES;
    }

    public function matches(string $text): bool
    {
        $compact = $this->compact($text);

        return $compact !== '' && in_array($compact, self::CUES, true);
    }

    private function compact(string $value): string
    {
        $lower = mb_strtolower(trim($value));

        return (string) preg_replace('/[\s\p{P}\p{S}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $lower);
    }
}
