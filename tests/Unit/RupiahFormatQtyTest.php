<?php

namespace Tests\Unit;

use App\Support\Rupiah;
use PHPUnit\Framework\TestCase;

/** Qty kelipatan 10 tidak boleh tampil kehilangan nolnya. */
class RupiahFormatQtyTest extends TestCase
{
    public function test_qty_bulat_kelipatan_10_utuh(): void
    {
        $this->assertSame('10', Rupiah::formatQty(10));
        $this->assertSame('100', Rupiah::formatQty(100));
        $this->assertSame('1000', Rupiah::formatQty('1000.00'));
        $this->assertSame('0', Rupiah::formatQty(0));
        $this->assertSame('2', Rupiah::formatQty(2));
    }

    public function test_qty_desimal_koma_tanpa_nol_ekor(): void
    {
        $this->assertSame('10,5', Rupiah::formatQty(10.50));
        $this->assertSame('10,25', Rupiah::formatQty('10.25'));
        $this->assertSame('0,5', Rupiah::formatQty(0.5));
        $this->assertSame('1,5', Rupiah::formatQty('1,50'));
    }
}
