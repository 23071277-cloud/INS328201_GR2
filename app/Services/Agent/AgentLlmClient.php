<?php

declare(strict_types=1);

namespace App\Services\Agent;

/** Hợp đồng gọi mô hình ngôn ngữ có function calling + streaming (Gemini là bản triển khai thật). */
interface AgentLlmClient
{
    public function model(): string;

    /**
     * @param array $request ['system'=>string,'contents'=>array,'tools'=>array,'tool_mode'=>string]
     * @param callable(string):void $onText nhận từng đoạn văn bản khi stream
     * @return array{parts:array,finish:string,usage:array,model:string}
     */
    public function stream(array $request, callable $onText): array;
}
