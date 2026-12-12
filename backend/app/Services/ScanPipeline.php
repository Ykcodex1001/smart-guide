<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/** Runs the scan-processing tools (Python): prepare, finish, local. */
class ScanPipeline
{
    /** Validate photos / extract video frames into $workDir/images. */
    public function prepare(array $inputs, string $workDir): array
    {
        return $this->run(['prepare', '--out', $workDir, ...$inputs]);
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

    private function run(array $args): array
    {
        $process = new Process([config('services.scan.python'), config('services.scan.script'), ...$args]);
        $process->setTimeout(config('services.scan.timeout'));
        $process->run();

        $result = json_decode($process->getOutput(), true);
        if (! is_array($result)) {
            throw new RuntimeException('scan_pipeline_failed: '.trim(substr($process->getErrorOutput(), -500)));
        }

        return $result;
    }
}
