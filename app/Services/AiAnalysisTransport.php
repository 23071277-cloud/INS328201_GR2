<?php
declare(strict_types=1);
namespace App\Services;
interface AiAnalysisTransport
{
 public function analyze(array $snapshot): array;
 public function provider(): string;
 public function model(): string;
}
