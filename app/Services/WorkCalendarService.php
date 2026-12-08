<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\ValidationException;
use App\Repositories\WorkCalendarRepository;
use Closure;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

final class WorkCalendarService
{
    private ?Closure $taskLoader;

    public function __construct(private ?WorkCalendarRepository $repository = null, ?callable $taskLoader = null)
    {
        $this->taskLoader = $taskLoader === null ? null : Closure::fromCallable($taskLoader);
    }

    public function feed(array $input, array $user): array
    {
        [$start, $end] = $this->range((string)($input['start'] ?? ''), (string)($input['end'] ?? ''));
        $filters = $this->filters($input, $user);
        $repo = $this->repository ?? new WorkCalendarRepository();
        $forcedAssignee = ($user['role'] ?? '') === 'ky_thuat' ? (int)$user['id'] : null;
        $raw = $this->taskLoader !== null
            ? ($this->taskLoader)($filters, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $forcedAssignee)
            : ($repo ?? new WorkCalendarRepository())->tasks($filters, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $forcedAssignee);
        $now = new DateTimeImmutable('now', $this->timezone());
        $events = [];
        $unscheduled = [];
        foreach ($raw['rows'] as $row) {
            $item = $this->map($row, $now);
            if ($item['due_at'] === null && $item['start_at'] === null) $unscheduled[] = $item;
            else $events[] = $item;
        }
        usort($events, static fn(array $a,array $b):int => strcmp((string)($a['start_at'] ?? $a['due_at']), (string)($b['start_at'] ?? $b['due_at'])) ?: strcmp($a['key'],$b['key']));
        usort($unscheduled, static fn(array $a,array $b):int => strcmp($b['assigned_at'],$a['assigned_at']) ?: strcmp($a['key'],$b['key']));

        return [
            'range'=>['start'=>$start->format('Y-m-d'),'end'=>$end->modify('-1 day')->format('Y-m-d')],
            'filters'=>$filters,'events'=>$events,'unscheduled'=>$unscheduled,
            'truncated'=>(bool)$raw['truncated'],'timezone'=>(string)config('app.timezone','Asia/Ho_Chi_Minh'),
        ];
    }

    public function options(array $user): array
    {
        $repo = $this->repository ?? new WorkCalendarRepository();
        return [
            'assignees'=>($user['role'] ?? '') === 'bql' ? $repo->assignees() : [],
            'buildings'=>$repo->buildings(),
        ];
    }

    public function monthRange(string $month): array
    {
        if (!preg_match('/^\d{4}-\d{2}$/', $month)) $month=(new DateTimeImmutable('now',$this->timezone()))->format('Y-m');
        $first=DateTimeImmutable::createFromFormat('!Y-m-d',$month.'-01',$this->timezone());
        if(!$first || $first->format('Y-m')!==$month) $first=new DateTimeImmutable('first day of this month',$this->timezone());
        $gridStart=$first->modify('monday this week');
        if($first->format('N')==='1') $gridStart=$first;
        return ['month'=>$first->format('Y-m'),'start'=>$gridStart->format('Y-m-d'),'end'=>$gridStart->add(new DateInterval('P41D'))->format('Y-m-d')];
    }

    private function range(string $startRaw,string $endRaw): array
    {
        $tz=$this->timezone();
        $start=DateTimeImmutable::createFromFormat('!Y-m-d',$startRaw,$tz);
        $endDay=DateTimeImmutable::createFromFormat('!Y-m-d',$endRaw,$tz);
        if(!$start||!$endDay||$start->format('Y-m-d')!==$startRaw||$endDay->format('Y-m-d')!==$endRaw)
            throw ValidationException::withMessage('Khoảng ngày không hợp lệ.','range');
        $end=$endDay->add(new DateInterval('P1D'));
        $days=(int)$start->diff($end)->format('%r%a');
        if($days<1||$days>370) throw ValidationException::withMessage('Khoảng lịch phải từ 1 đến 370 ngày.','range');
        return [$start,$end];
    }

    private function filters(array $input,array $user): array
    {
        $type=(string)($input['task_type']??'');
        $status=(string)($input['status']??'open');
        $building=(string)($input['building_id']??'');
        $assigned=(string)($input['assigned_to']??'');
        if(!in_array($type,['','inspection_case','recommendation_action'],true)) $type='';
        if(!in_array($status,['open','completed','cancelled','all'],true)) $status='open';
        if($building!==''&&!ctype_digit($building)) $building='';
        if(($user['role']??'')!=='bql'||($assigned!==''&&!ctype_digit($assigned))) $assigned='';
        return ['task_type'=>$type,'status'=>$status,'assigned_to'=>$assigned,'building_id'=>$building];
    }

    private function map(array $row,DateTimeImmutable $now): array
    {
        $inspection=$row['task_type']==='inspection_case';
        $canonical=$inspection
            ? ($row['status']==='da_giao'?'assigned':'completed')
            : ['cho_thuc_hien'=>'assigned','dang_thuc_hien'=>'in_progress','hoan_thanh'=>'completed','da_huy'=>'cancelled'][$row['status']];
        $due=$row['due_at'] ? (new DateTimeImmutable($row['due_at'],$this->timezone())) : null;
        $overdue=$due!==null&&!in_array($canonical,['completed','cancelled'],true)&&$due<$now;
        return [
            'key'=>$row['task_type'].':'.$row['id'],'source_type'=>$row['task_type'],'source_id'=>(int)$row['id'],
            'title'=>(string)$row['content'],'assigned_to'=>(int)$row['assigned_to'],'assignee'=>(string)$row['assigned_to_name'],
            'assigned_at'=>(string)$row['assigned_at'],'due_at'=>$due?->format(DATE_ATOM),
            'start_at'=>$row['start_at']??null,'end_at'=>$row['end_at']??null,'all_day'=>false,
            'status'=>$canonical,'source_status'=>(string)$row['status'],'overdue'=>$overdue,
            'task_url'=>base_url('/alerts/'.(int)$row['alert_id']),
            'alert_id'=>(int)$row['alert_id'],'utility_type'=>(string)$row['utility_type'],
            'building_id'=>$row['building_id']===null?null:(int)$row['building_id'],
            'building_code'=>$row['building_code'],'apartment_code'=>$row['apartment_code'],'meter_code'=>$row['meter_code'],
        ];
    }

    private function timezone(): DateTimeZone
    {
        return new DateTimeZone((string)config('app.timezone','Asia/Ho_Chi_Minh'));
    }
}