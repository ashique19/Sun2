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
     * @return array<string, string>
     */
    public static function mergedAnswersMap(?string $categoryRaw, ?string $materialRaw): array
    {
        return array_merge(
            self::parseAnswers($categoryRaw),
            self::parseAnswers($materialRaw),
        );
    }

    /**
     * Merge Category Q&A with Primary Material Q&A (Material overrides Category for the same question).
     *
     * @return list<string>
     */
    public static function mergedBulletsForInbox(?string $categoryRaw, ?string $materialRaw): array
    {
        $merged = self::mergedAnswersMap($categoryRaw, $materialRaw);
        if ($merged !== []) {
            return array_values($merged);
        }

        return array_values(array_unique(array_merge(
            self::bulletsForInbox($categoryRaw),
            self::bulletsForInbox($materialRaw),
        )));
    }

    /**
     * Match an inbound customer message against built-in and custom Q&A questions.
     *
     * @param  list<string>  $availableQuestionIds
     */
    public static function matchQuestionId(string $text, array $availableQuestionIds): ?string
    {
        $normalized = mb_strtolower(trim($text), 'UTF-8');
        if ($normalized === '' || $availableQuestionIds === []) {
            return null;
        }

        $compact = preg_replace('/[\s\p{P}]+/u', '', $normalized) ?? '';

        // Never treat customer address / phone-number order messages as product Q&A questions.
        $digitsOnly = preg_replace('/\D+/', '', $normalized) ?? '';
        if (preg_match('/(?:88)?01[3-9]\d{8}/', $digitsOnly) === 1) {
            return null;
        }
        foreach (['গ্রাম', 'উপজেলা', 'জেলা', 'থানা', 'ঠিকানা', 'মোবাইলনাম্বার', 'ফোননাম্বার', 'address'] as $addrCue) {
            if (str_contains($compact, $addrCue)) {
                return null;
            }
        }

        $builtinCues = [
            'water_care' => ['পানি', 'জললাগলে', 'জলেভিজ', 'পারফিউম', 'ভিজলে', 'ধোয়া', 'water', 'perfume', 'wash'],
            'color_guarantee' => [
                'কালারগ্যারান্টি', 'কালারগারান্টি', 'কালারযাবে', 'কালারনষ্ট', 'কালারউঠ', 'কালারথাকবে', 'কালারটিকে', 'কালারকতদিন',
                'কালো', 'গ্যারান্টি', 'গারান্টি', 'রংউঠ', 'রঙউঠ', 'রংনষ্ট', 'রঙনষ্ট', 'রংযাবে', 'রঙযাবে',
                'colorguarantee', 'colourguarantee', 'colorfade', 'colourfade', 'colorjabe', 'colourjabe',
                'colorthakbe', 'colourthakbe', 'colornosto', 'colournosto', 'coloruthe', 'colouruthe',
                'guarantee', 'fade', 'kalo', 'nosto', 'নষ্ট',
            ],
            'material' => ['ম্যাটেরিয়াল', 'মেটেরিয়াল', 'কিসের', 'কিদিয়ে', 'কিদিয়ে', 'পিতল', 'রুপা', 'রূপা', 'সিলভার', 'অক্সি', 'চাঁদি', 'চাদি', 'material', 'brass', 'silver', 'oxidized', 'metal'],
            'size_fit' => ['সাইজ', 'মাপ', 'লম্বা', 'ইঞ্চি', 'size', 'inch', 'lomba', 'adjustable'],
            'earring_included' => ['কানেরদুল', 'দুলসহ', 'earring', 'earing', 'kanerdul'],
        ];

        foreach ($builtinCues as $qid => $cues) {
            if (! in_array($qid, $availableQuestionIds, true)) {
                continue;
            }
            foreach ($cues as $cue) {
                $needle = preg_replace('/[\s\p{P}]+/u', '', mb_strtolower($cue, 'UTF-8')) ?? '';
                if ($needle !== '' && str_contains($compact, $needle)) {
                    return $qid;
                }
            }
        }

        // Fallback: match custom questions by significant keywords.
        $stopwords = ['কি', 'কী', 'নাকি', 'না', 'আছে', 'হবে', 'কেমন', 'কত', 'এইটা', 'এটা', 'is', 'the', 'it', 'a', 'or', 'are', 'will'];
        $questions = self::all();
        foreach ($questions as $q) {
            if (! in_array($q['id'], $availableQuestionIds, true) || isset($builtinCues[$q['id']])) {
                continue;
            }
            $tokens = preg_split('/[\s\p{P}]+/u', mb_strtolower($q['question'], 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $keywords = array_values(array_filter(
                $tokens,
                static fn (string $tok): bool => mb_strlen($tok, 'UTF-8') >= 3 && ! in_array($tok, $stopwords, true),
            ));
            if ($keywords === []) {
                continue;
            }
            foreach ($keywords as $kw) {
                if (str_contains($compact, $kw)) {
                    return $q['id'];
                }
            }
        }

        return null;
    }
}
