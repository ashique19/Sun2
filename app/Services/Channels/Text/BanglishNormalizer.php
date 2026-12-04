<?php

namespace App\Services\Channels\Text;

/**
 * Normalizes messy Bangla, Banglish (romanized Bengali), and English customer messages
 * with Unicode variant folding, stretched-character collapsing, phonetic folding,
 * and safe fuzzy token matching for typos.
 */
class BanglishNormalizer
{
    /** @var array<string, string> */
    private const BANGLA_MAP = [
        '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
        '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        // Decomposed Bangla nukta sequences → precomposed NFC forms
        "\u{09AF}\u{09BC}" => 'য়',
        "\u{09A1}\u{09BC}" => 'ড়',
        "\u{09A2}\u{09BC}" => 'ঢ়',
        // Zero-width joiners/non-joiners
        "\u{200C}" => '',
        "\u{200D}" => '',
    ];

    /**
     * Core normalization safe for all existing matchers:
     * lowercase, Bangla digits → ASCII, NFC Bangla nukta forms,
     * collapse 3+ repeated Latin letters (e.g. "hiiii" → "hii", "plzzz" → "plzz"),
     * and keep Bengali combining marks (matras) intact.
     */
    public function normalize(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, self::BANGLA_MAP);
        $text = preg_replace('/([a-z])\1{2,}/', '$1$1', $text) ?? $text;
        $text = preg_replace('/[^\p{L}\p{M}\p{N}\s]+/u', ' ', $text) ?? $text;

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    /**
     * Phonetic folding for Banglish / English typo tolerance.
     * Example: "kotoo daam phn" → "koto dam fn", "delivary" → "delivari".
     */
    public function phoneticFold(string $text): string
    {
        $normalized = $this->normalize($text);
        if ($normalized === '') {
            return '';
        }

        $tokens = explode(' ', $normalized);
        $folded = array_map(fn (string $token): string => $this->foldToken($token), $tokens);

        return implode(' ', $folded);
    }

    /**
     * Check whether any token in $text matches any keyword in $keywords
     * via exact match, phonetic-folded match, or Levenshtein distance <= $maxDistance
     * (only for Latin tokens of length >= 5 to avoid short-word false positives).
     *
     * @param  list<string>  $keywords
     */
    public function fuzzyContainsKeyword(string $text, array $keywords, int $maxDistance = 1): bool
    {
        $normalized = $this->normalize($text);
        if ($normalized === '' || $keywords === []) {
            return false;
        }

        $tokens = explode(' ', $normalized);
        $foldedTokens = array_map(fn (string $t): string => $this->foldToken($t), $tokens);

        foreach ($keywords as $keyword) {
            $normKey = $this->normalize($keyword);
            if ($normKey === '') {
                continue;
            }

            if (in_array($normKey, $tokens, true)) {
                return true;
            }

            $foldedKey = $this->foldToken($normKey);
            if ($foldedKey !== '' && in_array($foldedKey, $foldedTokens, true)) {
                return true;
            }

            if ($maxDistance <= 0 || ! preg_match('/^[a-z]{5,}$/', $foldedKey)) {
                continue;
            }

            foreach ($foldedTokens as $token) {
                if (! preg_match('/^[a-z]{4,}$/', $token)) {
                    continue;
                }
                if (abs(strlen($token) - strlen($foldedKey)) > $maxDistance) {
                    continue;
                }
                if (levenshtein($token, $foldedKey) <= $maxDistance) {
                    return true;
                }
            }
        }

        return false;
    }

    private function foldToken(string $token): string
    {
        if (! preg_match('/^[a-z0-9]+$/', $token)) {
            return $token;
        }

        $token = strtr($token, [
            'ph' => 'f',
            'bh' => 'v',
            'kh' => 'k',
            'gh' => 'g',
            'sh' => 's',
            'ch' => 'c',
            'th' => 't',
            'dh' => 'd',
            'ee' => 'i',
            'oo' => 'u',
            'aa' => 'a',
            'ou' => 'o',
            'au' => 'o',
            'y' => 'i',
        ]);

        return preg_replace('/([a-z])\1+/', '$1', $token) ?? $token;
    }
}
