<?php

namespace Tests\Unit;

use App\Support\AmountInWords;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    #[Test]
    public function it_converts_zero_amount(): void
    {
        $this->assertSame('OMR Zero Only', AmountInWords::inWords(0.000));
    }

    #[Test]
    public function it_converts_zero_rials_with_baisa(): void
    {
        $this->assertSame('OMR Five Hundred Baisa Only', AmountInWords::inWords(0.500));
    }

    #[Test]
    public function it_converts_single_rial_with_zero_baisa(): void
    {
        $this->assertSame('OMR One Only', AmountInWords::inWords(1.000));
    }

    #[Test]
    public function it_converts_amount_with_decimals_and_odd_baisa(): void
    {
        $this->assertSame('OMR Twenty One and Eight Hundred Two Baisa Only', AmountInWords::inWords(21.802));
    }

    #[Test]
    public function it_converts_one_hundred_rials(): void
    {
        $this->assertSame('OMR One Hundred Only', AmountInWords::inWords(100.000));
    }

    #[Test]
    public function it_converts_sample_amount_726_450(): void
    {
        $this->assertSame('OMR Seven Hundred Twenty Six and Four Hundred Fifty Baisa Only', AmountInWords::inWords(726.450));
    }

    #[Test]
    public function it_converts_thousands_with_baisa(): void
    {
        $this->assertSame('OMR One Thousand Two Hundred Thirty Four and Five Hundred Sixty Seven Baisa Only', AmountInWords::inWords(1234.567));
    }

    #[Test]
    public function it_converts_one_million_rials(): void
    {
        $this->assertSame('OMR One Million Only', AmountInWords::inWords(1000000.000));
    }
}
