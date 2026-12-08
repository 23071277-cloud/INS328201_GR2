<?php
/**
 * Máy chủ Gemini GIẢ LẬP cho kiểm thử tự động (php -S). KHÔNG dùng trong ứng dụng thật.
 * Mỗi request lấy phản hồi kế tiếp trong hàng đợi MOCK_DIR/queue.json; ghi request vào MOCK_DIR/requests.jsonl.
 * Phần tử hàng đợi: {"status":503} | {"parts":[...], "chunks":true} | {"match_model":"x", ...}
 */
$dir = getenv('MOCK_DIR') ?: sys_get_temp_dir() . '/mockgem';
$uri = $_SERVER['REQUEST_URI'] ?? '';
$body = file_get_contents('php://input');
preg_match('~/models/([^:/]+):streamGenerateContent~', $uri, $m);
$model = $m[1] ?? '?';
file_put_contents($dir . '/requests.jsonl', json_encode(['model' => $model, 'key' => $_SERVER['HTTP_X_GOOG_API_KEY'] ?? '', 'body' => json_decode($body, true)], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
$fp = fopen($dir . '/queue.json', 'c+');
flock($fp, LOCK_EX);
$queue = json_decode(stream_get_contents($fp) ?: '[]', true) ?: [];
$item = array_shift($queue);
ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($queue, JSON_UNESCAPED_UNICODE)); flock($fp, LOCK_UN); fclose($fp);
if ($item === null) { http_response_code(500); echo '{"error":{"message":"mock queue empty"}}'; return; }
if (isset($item['status'])) { http_response_code($item['status']); header('Content-Type: application/json'); echo $item['body'] ?? json_encode(['error' => ['code' => $item['status'], 'message' => 'mock ' . $item['status']]]); return; }
header('Content-Type: text/event-stream');
$usage = ['promptTokenCount' => 100, 'candidatesTokenCount' => 20, 'totalTokenCount' => 120];
$parts = $item['parts'];
$events = [];
foreach ($parts as $p) {
    if (isset($p['text']) && !empty($item['chunks'])) {
        foreach (preg_split('/(?<=\s)/u', $p['text'], -1, PREG_SPLIT_NO_EMPTY) as $w) $events[] = [['text' => $w]];
    } else { $events[] = [$p]; }
}
foreach ($events as $i => $ps) {
    $c = ['candidates' => [['content' => ['role' => 'model', 'parts' => $ps]] + ($i === count($events) - 1 ? ['finishReason' => 'STOP'] : [])]];
    if ($i === count($events) - 1) $c['usageMetadata'] = $usage;
    echo 'data: ' . json_encode($c, JSON_UNESCAPED_UNICODE) . "\r\n\r\n";
    @ob_flush(); flush();
}
