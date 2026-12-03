<?php

namespace App\Http\Resources;

use App\Models\ToolImage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A screenshot with its absolute public URL.
 *
 * @mixin ToolImage
 */
class ToolImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'original_name' => $this->original_name,
            'size' => $this->size,
        ];
    }
}
