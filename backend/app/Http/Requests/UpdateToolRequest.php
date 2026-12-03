<?php

namespace App\Http\Requests;

use App\Models\Tool;
use Illuminate\Validation\Rule;

/**
 * Same fields as creating a tool; the unique-name check ignores the tool being updated.
 * Sent as `POST /api/tools/{tool}` with `_method=PUT`.
 *
 * `remove_image_ids[]` lists screenshots of this tool to delete; new ones come in `images[]`.
 */
class UpdateToolRequest extends StoreToolRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'remove_image_ids' => ['nullable', 'array'],
            'remove_image_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('tool_images', 'id')->where('tool_id', $this->ignoreToolId()),
            ],
        ];
    }

    protected function ignoreToolId(): ?int
    {
        $tool = $this->route('tool');

        return $tool instanceof Tool ? $tool->id : null;
    }

    protected function existingImageCount(): int
    {
        $tool = $this->route('tool');

        return $tool instanceof Tool ? $tool->images()->reorder()->count() : 0;
    }

    /**
     * Only ids that passed validation count, so a bad id cannot lower the total.
     *
     * @return list<int>
     */
    protected function removableImageIds(): array
    {
        $ids = $this->input('remove_image_ids');

        if (! is_array($ids) || $this->validator->errors()->hasAny(['remove_image_ids', 'remove_image_ids.*'])) {
            return [];
        }

        return array_values(array_map('intval', $ids));
    }
}
