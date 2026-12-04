<?php

namespace Tests\Unit;

use App\Services\Channels\Text\BanglishNormalizer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BanglishNormalizerTest extends TestCase
{
    private function normalizer(): BanglishNormalizer
    {
        return new BanglishNormalizer;
    }

    #[Test]
    public function normalizes_bangla_digits_decomposed_nukta_and_stretched_latin_letters(): void
    {
        $n = $this->normalizer();

        $this->assertSame('hii plzz 1200', $n->normalize('Hiiiiii plzzzz ১২০০'));
        $this->assertSame('সময় ছাড় দেন', $n->normalize("সম\u{09AF}\u{09BC} ছা\u{09A1}\u{09BC} দেন"));
        // Preserves valid double letters like "hello" and "book"
        $this->assertSame('hello book', $n->normalize('Hello book'));
    }

    #[Test]
    public function folds_common_banglish_phonetic_variants(): void
    {
        $n = $this->normalizer();

        $this->assertSame($n->phoneticFold('discount'), $n->phoneticFold('discaunt'));
        $this->assertSame($n->phoneticFold('phone'), $n->phoneticFold('fone'));
        $this->assertSame($n->phoneticFold('bhai'), $n->phoneticFold('vai'));
        $this->assertSame($n->phoneticFold('daam'), $n->phoneticFold('dam'));
    }

    #[Test]
    public function fuzzy_matches_typos_on_longer_words_without_short_word_false_positives(): void
    {
        $n = $this->normalizer();

        $this->assertTrue($n->fuzzyContainsKeyword('vai delivary charge koto?', ['delivery']));
        $this->assertTrue($n->fuzzyContainsKeyword('vai delivry charge koto?', ['delivery']));
        $this->assertTrue($n->fuzzyContainsKeyword('color guarenty ase?', ['guarantee']));
        $this->assertTrue($n->fuzzyContainsKeyword('ektu discaunt diben?', ['discount']));
        $this->assertFalse($n->fuzzyContainsKeyword('hi apu', ['delivery', 'discount', 'guarantee']));
    }
}
