<?php

namespace App\Http\Requests;

use App\Support\RoomGeometry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Room dimensions (cm) and its doors/windows. Sending "openings" replaces them all. */
class RoomRequest extends FormRequest
{
    public const ROOM_TYPES = ['bedroom', 'living-room', 'dining-room', 'office', 'kids-room'];

    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:100'],
            'room_type' => [$required, Rule::in(self::ROOM_TYPES)],
            'length' => [$required, 'numeric', 'between:100,3000'],
            'width' => [$required, 'numeric', 'between:100,3000'],
            'height' => [$required, 'numeric', 'between:180,600'],
            'retain_scan_media' => ['sometimes', 'boolean'],
            'wall_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'floor_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'wall_colors' => ['nullable', 'array:north,south,west,east'],
            'wall_colors.*' => ['regex:/^#[0-9a-fA-F]{6}$/'],
            'openings' => ['sometimes', 'array', 'max:20'],
            'openings.*.opening_type' => ['required', Rule::in(['door', 'window'])],
            'openings.*.wall_id' => ['required', Rule::in(RoomGeometry::WALLS)],
            'openings.*.position_x' => ['required', 'numeric', 'min:0'],
            'openings.*.position_y' => ['nullable', 'numeric', 'min:0'],
            'openings.*.width' => ['required', 'numeric', 'gt:0'],
            'openings.*.height' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /** Each opening must fit inside its wall; doors start at the floor. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $room = $this->route('room');
            $length = (float) ($this->input('length') ?? $room?->length);
            $width = (float) ($this->input('width') ?? $room?->width);
            $height = (float) ($this->input('height') ?? $room?->height);

            foreach ($this->input('openings', []) as $i => $o) {
                $wall = RoomGeometry::wallLength($o['wall_id'], $length, $width);
                $y = $o['opening_type'] === 'door' ? 0 : (float) ($o['position_y'] ?? 0);

                if ($o['position_x'] + $o['width'] > $wall) {
                    $validator->errors()->add("openings.$i.width", __('api.opening_outside_wall'));
                }
                if ($y + $o['height'] > $height) {
                    $validator->errors()->add("openings.$i.height", __('api.opening_too_tall'));
                }
            }
        }];
    }
}
