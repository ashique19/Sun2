<?php

namespace App\Services\Channels\Contracts;

interface IntentMatcherInterface
{
    /**
     * Intent identifier (e.g. price, delivery, greeting, color_guarantee, negotiate).
     */
    public function intent(): string;

    /**
     * Determine if given text matches this intent.
     */
    public function matches(string $text): bool;

    /**
     * List of cues associated with this intent.
     *
     * @return list<string>
     */
    public function cues(): array;
}
