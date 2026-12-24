<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/** Runs the scan-processing tools (Python): prepare, finish, local. */
class ScanPipeline
{
    /** Validate photos / extract video frames into $workDir/images. */
    public function prepare(array $inputs, string $workDir, ?int $minImages = null): array
    {
        $args = ['prepare', '--out', $workDir];
        if ($minImages !== null) {
            $args = [...$args, '--min-images', (string) $minImages];
        }

        return $this->run([...$args, ...$inputs]);
    }

    /** Claude describes the piece from its photos (spec written to $specPath). */
    public function describe(array $photos, string $category, string $name, array $dimsCm, string $specPath): array
    {
        return $this->run(
            ['describe', '--category', $category, '--name', $name, '--dims', ...array_map('strval', $dimsCm), '--out', $specPath, ...$photos],
            ['ANTHROPIC_API_KEY' => (string) config('services.claude.key'), 'CLAUDE_3D_MODEL' => (string) config('services.claude.model')],
        );
    }

    /** Build the GLB from a description at the real dimensions (Blender, render/furniture/build.py). */
    public function build(string $specPath, array $dimsCm, string $out): array
    {
        $process = new Process([config('services.render.python'), base_path('../render/furniture/build.py'), $specPath, ...array_map('strval', $dimsCm), $out]);
        $process->setTimeout(600);
        $process->run();
        $lines = array_filter(explode("\n", trim($process->getOutput())), fn ($l) => str_starts_with($l, '{'));
        $result = json_decode((string) end($lines), true);
        if (! is_array($result)) {
            throw new RuntimeException('build_failed: '.trim(substr($process->getErrorOutput(), -300)));
        }

        return $result;
    }

    /** Orient + calibrate a reconstructed GLB to the product's dimensions (cm). */
    public function finish(string $src, string $dst, array $dimsCm, array $corrections = []): array
    {
        $args = ['finish', '--src', $src, '--dst', $dst, '--dims', ...array_map('strval', $dimsCm)];
        if ($corrections) {
            $args = [...$args, '--correct', ...$corrections];
        }

        return $this->run($args);
    }

    /** Experimental CPU photogrammetry from $workDir/images. */
    public function local(string $workDir, array $dimsCm): array
    {
        return $this->run(['local', '--out', $workDir, '--dims', ...array_map('strval', $dimsCm)]);
    }

    /** Wall and floor colors from room photos; $walls[i] names the wall photo i faces (or null). */
    public function colors(array $photos, array $walls = []): array
    {
        $args = ['colors', ...$photos];
        if ($walls) {
            $args = [...$args, '--walls', ...array_map(fn ($w) => $w ?: '-', $walls)];
        }

        return $this->run($args);
    }

    private function run(array $args, array $env = []): array
    {
        $process = new Process([config('services.scan.python'), config('services.scan.script'), ...$args], null, $env ?: null);
        $process->setTimeout(config('services.scan.timeout'));
        $process->run();

        $result = json_decode($process->getOutput(), true);
        if (! is_array($result)) {
            throw new RuntimeException('scan_pipeline_failed: '.trim(substr($process->getErrorOutput(), -500)));
        }

        return $result;
    }
}
