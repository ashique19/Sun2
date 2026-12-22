<?php

namespace App\Support;

class StorefrontSearchExpander
{
    /**
     * Bidirectional Bangla / Banglish / English jewelry synonym groups.
     *
     * @var list<list<string>>
     */
    private const SYNONYM_GROUPS = [
        ['nupur', 'nopor', 'anklet', 'payel', 'নূপুর', 'নুপুর', 'পায়েল', 'পায়েল'],
        ['bala', 'churi', 'bangle', 'bangles', 'kankon', 'বালা', 'চুড়ি', 'চুড়ি', 'চুরি', 'কাঁকন', 'কঙ্কন'],
        ['dul', 'kaner', 'earring', 'earrings', 'jhumka', 'jhumko', 'দুল', 'কানের', 'ঝুমকা', 'ঝুমকো'],
        ['mala', 'har', 'haar', 'necklace', 'set', 'মালা', 'হার', 'নেকলেস', 'সেট'],
        ['choker', 'chokar', 'চোকার'],
        ['ring', 'rings', 'angti', 'finger', 'আংটি', 'আংটা', 'রিং'],
        ['pitol', 'pital', 'brass', 'পিতল', 'পিতলের', 'ব্রাস'],
        ['oxi', 'oksi', 'oxidized', 'oxidised', 'অক্সি', 'অক্সিডাইজড'],
        ['silver', 'rupa', 'rupar', 'সিলভার', 'রূপা', 'রুপা', 'রূপার'],
        ['gold', 'golden', 'sonali', 'গোল্ডেন', 'গল্ডেন', 'গোল্ড', 'সোনালী', 'সোনালি'],
        ['antique', 'antik', 'এন্টিক', 'অ্যান্টিক'],
        ['pahari', 'pahadi', 'alchora', 'পাহাড়ি', 'পাহাড়ি', 'আলছড়া', 'আলছড়া'],
        ['pearl', 'mukta', 'puti', 'মুক্তা', 'পুঁতি', 'পার্ল'],
        ['stone', 'pathor', 'পাথর', 'স্টোন'],
        ['tikli', 'maang', 'টিকলি'],
        ['nath', 'nolok', 'nosepin', 'নথ', 'নোলক', 'নাকফুল'],
        ['bicha', 'komor', 'waist', 'বিছা', 'কোমর'],
        ['hair', 'khopa', 'clip', 'খোঁপা', 'ক্লিপ', 'কাঁটা'],
    ];

    /**
     * Split a search query into normalized tokens, each expanded with its synonyms.
     *
     * @return list<list<string>>
     */
    public static function expandTokens(string $term): array
    {
        $term = trim($term);
        if ($term === '') {
            return [];
        }

        $rawTokens = preg_split('/[\s,\/\-_+]+/u', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $expanded = [];

        foreach ($rawTokens as $token) {
            $token = trim($token);
            if ($token === '' || mb_strlen($token) < 2) {
                continue;
            }

            $lower = mb_strtolower($token);
            $variants = [$token];

            foreach (self::SYNONYM_GROUPS as $group) {
                foreach ($group as $word) {
                    if ($lower === $word || str_starts_with($lower, $word) || str_starts_with($word, $lower)) {
                        $variants = [...$variants, ...$group];
                        break;
                    }
                }
            }

            $expanded[] = array_values(array_unique($variants));
        }

        if ($expanded === []) {
            return [[$term]];
        }

        return array_slice($expanded, 0, 5);
    }
}
