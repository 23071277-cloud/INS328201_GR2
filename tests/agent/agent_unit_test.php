<?php
/**
 * Kiểm thử đơn vị Energy AI Assistant (không mạng, không ghi CSDL).
 * Chạy: php tests/agent/agent_unit_test.php [db_name]   (db chỉ được đọc; mặc định theo .env)
 */
declare(strict_types=1);
if (!function_exists('agent_rrmdir')) {
    /** Xóa thư mục tạm (chạy được cả Windows lẫn Linux, không gọi lệnh rm). */
    function agent_rrmdir(string $dir): void
    {
        if (!is_dir($dir)) return;
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}

if (isset($argv[1])) { putenv('DB_DATABASE=' . $argv[1]); $_ENV['DB_DATABASE'] = $argv[1]; }
require dirname(__DIR__, 2) . '/bootstrap.php';

use App\Services\Agent\AgentConversationStore;
use App\Services\Agent\AgentLlmClient;
use App\Services\Agent\AgentRedactor;
use App\Services\Agent\AgentRuntime;
use App\Services\Agent\AgentToolbox;

$pass = 0; $fail = 0;
function ok(bool $c, string $n, string $d = ''): void { global $pass, $fail; $c ? $pass++ : $fail++; echo ($c ? '  PASS ' : '  FAIL ') . $n . ($c || $d === '' ? '' : ' :: ' . $d) . "\n"; }

/** Client giả: trả lần lượt các phản hồi đã định; ghi lại request. */
final class ScriptedClient implements AgentLlmClient
{
    public array $requests = [];
    public function __construct(private array $script) {}
    public function model(): string { return 'scripted'; }
    public function stream(array $request, callable $onText): array
    {
        $this->requests[] = $request;
        $parts = array_shift($this->script) ?? [['text' => '']];
        foreach ($parts as $p) if (isset($p['text'])) $onText($p['text']);
        return ['parts' => $parts, 'finish' => 'STOP', 'usage' => ['totalTokenCount' => 10], 'model' => 'scripted'];
    }
}
$dir = sys_get_temp_dir() . '/agent_unit_' . getmypid(); @mkdir($dir);
register_shutdown_function(fn () => agent_rrmdir($dir));
$cfg = ['max_steps' => 4, 'max_tool_calls' => 6, 'history_turns' => 4, 'tool_result_chars' => 3000, 'rate_limit' => 100, 'rate_window_seconds' => 600];
function run(array $script, array $user = ['id' => 1, 'role' => 'bql'], ?array $c = null, string $q = 'câu hỏi'): array
{
    global $dir, $cfg;
    $client = new ScriptedClient($script);
    $events = [];
    $res = (new AgentRuntime($client, new AgentToolbox($user), new AgentConversationStore((int) $user['id'], $dir), $user, $c ?? $cfg))
        ->run($q, function (string $e, array $d) use (&$events) { $events[] = [$e, $d]; });
    return ['res' => $res, 'events' => $events, 'client' => $client];
}
$fc = fn (string $n, array $a = []) => [['functionCall' => ['name' => $n, 'args' => $a]]];

echo "Redactor\n";
ok(AgentRedactor::text('Liên hệ a.b@c.vn hoặc 0987 654 321') === 'Liên hệ [email] hoặc [sđt]', 'che email + SĐT');
ok(AgentRedactor::text('api_key=AIzaXYZ123 ok') === '[ẩn] ok', 'che khóa bí mật');
ok(AgentRedactor::text('Công tơ E-0123456789, kỳ 12/2026') === 'Công tơ E-0123456789, kỳ 12/2026', 'không che mã công tơ / kỳ');
ok(mb_strlen((string) AgentRedactor::text(str_repeat('x', 900), 100)) === 100, 'cắt độ dài');

echo "Toolbox\n";
$tb = new AgentToolbox(['id' => 1, 'role' => 'bql']);
$opts = $tb->execute('list_scope_options', []);
$p0 = $opts['data']['periods'][0]['period'] ?? null;
[$mm, $yy] = explode('/', (string) $p0);
ok($tb->execute('get_overview', ['period' => $yy . '-' . $mm])['data']['period'] === $p0, 'hiểu kỳ dạng YYYY-MM');
ok($tb->execute('get_overview', ['period' => (int) $mm . '/' . $yy])['data']['period'] === $p0, 'hiểu kỳ dạng M/YYYY');
ok(($tb->execute('get_overview', ['period' => '01/1999'])['ok'] ?? true) === false, 'kỳ không tồn tại → báo thiếu dữ liệu, không bịa');
ok(($tb->execute('get_alert_detail', ['alert_id' => 'abc'])['ok'] ?? true) === false, 'tham số sai kiểu bị từ chối an toàn');
ok(($tb->execute('present_visual', [])['ok'] ?? true) === false, 'present_visual không thực thi như công cụ dữ liệu');
foreach (['ky_thuat' => ['compare_consumption', 'list_baselines'], 'ke_toan' => ['compare_consumption', 'list_baselines', 'list_work_tasks']] as $role => $denied) {
    $t = new AgentToolbox(['id' => 9, 'role' => $role]);
    $names = array_column($t->declarations(), 'name');
    ok(array_intersect($denied, $names) === [] && array_reduce($denied, fn ($c, $n) => $c && ($t->execute($n, [])['permission_denied'] ?? false), true), "$role: khai báo + thực thi đều chặn " . implode(',', $denied));
}
ok((new AgentToolbox(['id' => 9, 'role' => 'khach']))->declarations() === [['name' => 'present_visual'] + (new ReflectionMethod(AgentToolbox::class, 'specs'))->invoke(null)['present_visual']['decl']], 'vai trò lạ: không có công cụ dữ liệu nào');
$json = json_encode(array_map(fn ($n) => $tb->execute($n, ['limit' => 40, 'status' => 'all']), ['get_apartment_consumption', 'list_alerts', 'list_work_tasks']), JSON_UNESCAPED_UNICODE);
ok(!preg_match('/full_name|resident|email|phone|"assigned_to":\s*\d/i', $json), 'kết quả công cụ không có trường họ tên/email/SĐT/id nhân sự');

echo "Runtime\n";
$ov = $tb->execute('get_apartment_consumption', ['period' => $p0, 'limit' => 3]);
$firstVal = null; foreach ($ov['data']['rows'] as $row) foreach ($row as $k => $v) if (str_ends_with($k, '_kwh') && is_float($v)) { $firstVal ??= $v; }
$r = run([$fc('get_apartment_consumption', ['period' => $p0, 'limit' => 3]), [['functionCall' => ['name' => 'present_visual', 'args' => ['type' => 'kpi', 'title' => 't', 'items' => [['label' => 'a', 'value' => $firstVal], ['label' => 'b', 'value' => 424242.42]]]]]], [['text' => 'Xong.']]]);
$blocks = array_values(array_filter($r['events'], fn ($e) => $e[0] === 'block'));
ok(count($blocks) === 1 && count($blocks[0][1]['items']) === 1 && ($blocks[0][1]['dropped'] ?? 0) === 1, 'KPI: giữ số có trong dữ liệu, bỏ số bịa', json_encode($blocks, JSON_UNESCAPED_UNICODE));
$r = run([$fc('get_overview'), [['text' => 'Mức tăng 12,5% và tổng 3.360,2 kWh; 7.777.777 đ.']]], q: 'x');
$warn = array_values(array_filter($r['events'], fn ($e) => $e[0] === 'warning'));
ok(count($warn) === 1 && in_array('7.777.777', $warn[0][1]['values'], true), 'văn bản: phát hiện số không khớp dữ liệu', json_encode($warn, JSON_UNESCAPED_UNICODE));
$r = run(array_fill(0, 10, $fc('list_scope_options')), c: ['max_steps' => 3] + $cfg);
ok(count($r['client']->requests) === 4 && $r['client']->requests[3]['tool_mode'] === 'NONE', 'giới hạn số bước: vòng cuối tắt công cụ');
$r = run([$fc('list_alerts', ['limit' => 40, 'status' => 'all']), [['text' => 'ok']]], c: ['tool_result_chars' => 2000] + $cfg);
$sent = json_encode($r['client']->requests[1]['contents'][array_key_last($r['client']->requests[1]['contents'])], JSON_UNESCAPED_UNICODE);
ok(strlen($sent) < 4500 && str_contains($sent, '"truncated":true'), 'cắt kết quả công cụ quá lớn (giới hạn token)', (string) strlen($sent));
$r = run([[['text' => '']]], q: 'x');
ok(str_contains($r['res']['text'] ?? '', 'chưa tạo được'), 'model trả rỗng → thông báo rõ, không bịa');
$r = run([], q: "   \x00 ");
ok(($r['res']['ok'] ?? true) === false, 'câu hỏi rỗng bị từ chối');

echo "\nKẾT QUẢ: $pass PASS, $fail FAIL\n";
exit($fail > 0 ? 1 : 0);
