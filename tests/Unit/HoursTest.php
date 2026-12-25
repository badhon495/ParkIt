<?php

namespace Tests\Unit;

use App\Support\Hours;
use PHPUnit\Framework\TestCase;

class HoursTest extends TestCase
{
    public function test_label_joins_neighbours_and_survives_bad_data(): void
    {
        $this->assertSame('08:00–10:00, 14:00–15:00', Hours::label('["14","8",9]'));
        $this->assertSame('23:00–00:00', Hours::label('[23]'));
        $this->assertSame('all day', Hours::label(json_encode(range(0, 23))));
        $this->assertSame('', Hours::label(null));
        $this->assertSame([8], Hours::list('["8","<script>",8]'));
    }
}
