<?php

namespace Tests\Unit\Services\Matching;

use App\Services\Matching\Support\CosineSimilarity;
use PHPUnit\Framework\TestCase;

final class CosineSimilarityTest extends TestCase
{
    public function test_cosine_is_scale_independent_and_handles_opposite_vectors(): void
    {
        $this->assertEqualsWithDelta(0.6, CosineSimilarity::between([3, 4], [2, 0]), 0.00001);
        $this->assertSame(-1.0, CosineSimilarity::between([1, 0], [-1, 0]));
        $this->assertNull(CosineSimilarity::between([0, 0], [0, 1]));
        $this->assertNull(CosineSimilarity::between([1], [1, 0]));
    }

    public function test_wire_vectors_require_finite_numbers_and_unit_length(): void
    {
        $this->assertTrue(CosineSimilarity::isUnitVector([0.6, 0.8], 2));
        $this->assertFalse(CosineSimilarity::isUnitVector([1, INF], 2));
        $this->assertFalse(CosineSimilarity::isUnitVector([NAN, 0], 2));
        $this->assertFalse(CosineSimilarity::isUnitVector(['1', 0], 2));
        $this->assertFalse(CosineSimilarity::isUnitVector([0, 0], 2));
        $this->assertFalse(CosineSimilarity::isUnitVector([1], 2));
    }
}
