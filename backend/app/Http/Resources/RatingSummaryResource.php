<?php

namespace App\Http\Resources;

use App\Models\Tool;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * `{ average, count, mine }` of one tool (Day 5, D3). `average` has one decimal, `null` without ratings;
 * `mine` is the viewer's own rating or `null`.
 *
 * Reads the attributes `Tool::withRatingSummary()` / `loadRatingSummaryFor()` add. A tool loaded without
 * them throws here instead of answering `count: 0` (a forgotten load would otherwise ship silently as
 * "nobody rated" and, worse, as a hidden extra query per row).
 *
 * @mixin Tool
 */
class RatingSummaryResource extends JsonResource
{
    private const ATTRIBUTES = ['ratings_avg_rating', 'ratings_count', 'my_rating'];

    /**
     * @return array{average: float|null, count: int, mine: int|null}
     */
    public function toArray(Request $request): array
    {
        foreach (self::ATTRIBUTES as $attribute) {
            if (! array_key_exists($attribute, $this->resource->getAttributes())) {
                throw new LogicException("The tool was loaded without the rating summary ({$attribute} is missing). Use Tool::withRatingSummary() or loadRatingSummaryFor().");
            }
        }

        $count = (int) $this->ratings_count;

        return [
            // MySQL's AVG() is a decimal string, SQLite's a float: cast first.
            'average' => $count === 0 ? null : round((float) $this->ratings_avg_rating, 1),
            'count' => $count,
            'mine' => $this->my_rating === null ? null : (int) $this->my_rating,
        ];
    }
}
