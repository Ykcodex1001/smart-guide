<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Room;
use Illuminate\Support\Collection;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Bridge to the Python design engine (ai-engine/run.py).
 * Only real, published catalog products are sent to it, so every item in a
 * generated design is a product a merchant actually sells.
 */
class DesignEngine
{
    /**
     * @param  Collection<int, Product>  $products  with category loaded
     * @param  list<string>|null  $categories
     */
    public function generate(Room $room, float $budget, Collection $products, ?array $categories = null, int $maxOptions = 3): array
    {
        return $this->run([
            'action' => 'generate',
            'room' => $this->roomPayload($room),
            'budget' => $budget,
            'max_options' => $maxOptions,
            'categories' => $categories,
            'products' => $products->map(fn (Product $p) => [
                'id' => $p->id,
                'store_id' => $p->store_id,
                'category' => $p->category->slug,
                'price' => (float) $p->price,
                'length' => (float) $p->length,
                'width' => (float) $p->width,
                'height' => (float) $p->height,
            ])->values()->all(),
        ]);
    }

    /** @param list<array{key: mixed, length: float, width: float, height: float, position: array, rotation_y: float}> $items */
    public function validate(Room $room, array $items): array
    {
        return $this->run(['action' => 'validate', 'room' => $this->roomPayload($room), 'items' => $items]);
    }

    private function roomPayload(Room $room): array
    {
        return [
            'length' => (float) $room->length,
            'width' => (float) $room->width,
            'height' => (float) $room->height,
            'room_type' => $room->room_type,
            'openings' => $room->openings->map(fn ($o) => [
                'opening_type' => $o->opening_type,
                'wall_id' => $o->wall_id,
                'position_x' => (float) $o->position_x,
                'position_y' => (float) $o->position_y,
                'width' => (float) $o->width,
                'height' => (float) $o->height,
            ])->all(),
        ];
    }

    private function run(array $request): array
    {
        $config = config('services.ai_engine');
        $process = new Process([$config['python'], $config['script']]);
        $process->setInput(json_encode($request));
        $process->setTimeout($config['timeout']);
        $process->run();

        $result = json_decode($process->getOutput(), true);
        if (! is_array($result)) {
            throw new RuntimeException('Design engine failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));
        }

        return $result;
    }
}
