<?php
require_once BASE_PATH . '/resources/views/partials/ui_icon.php';
$feedJson=json_encode($calendarFeed,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
$f=$calendarFeed['filters'];
// Tóm tắt tháng (chỉ đọc): cùng bộ lọc nhưng mọi trạng thái, để đếm hoàn thành / đang xử lý / quá hạn.
try {
    $wcAll=(new \App\Services\WorkCalendarService())->feed(['task_type'=>(string)$f['task_type'],'status'=>'all','assigned_to'=>(string)$f['assigned_to'],'building_id'=>(string)$f['building_id'],'start'=>$calendarRange['start'],'end'=>$calendarRange['end']],auth_user());
} catch (\Throwable) { $wcAll=$calendarFeed; }
$wcItems=array_values(array_filter(array_merge($wcAll['events']??[],$wcAll['unscheduled']??[]),static fn($i)=>($i['status']??'')!=='cancelled'));
$wcTotal=count($wcItems);
$wcDone=count(array_filter($wcItems,static fn($i)=>$i['status']==='completed'));
$wcLate=count(array_filter($wcItems,static fn($i)=>$i['status']!=='completed'&&!empty($i['overdue'])));
$wcDoing=$wcTotal-$wcDone-$wcLate;
$wcPct=static fn(int $n)=>$wcTotal>0?(int)round(100*$n/$wcTotal):0;
$wcOpen=array_values(array_filter($wcItems,static fn($i)=>$i['status']!=='completed'));
$wcToday=(new DateTimeImmutable('now',new DateTimeZone((string)($wcAll['timezone']??'Asia/Ho_Chi_Minh'))))->format('Y-m-d');
usort($wcOpen,static function($a,$b){ $ka=[empty($a['overdue'])?1:0,$a['due_at']===null?1:0,(string)$a['due_at']]; $kb=[empty($b['overdue'])?1:0,$b['due_at']===null?1:0,(string)$b['due_at']]; return $ka<=>$kb; });
$wcFocus=array_slice($wcOpen,0,5);
$wcInspectOpen=count(array_filter($wcOpen,static fn($i)=>$i['source_type']==='inspection_case'));
$wcActionOpen=count(array_filter($wcOpen,static fn($i)=>$i['source_type']==='recommendation_action'));
$wcStatusLabel=static fn(array $i):array=>$i['status']==='completed'?['Hoàn thành','done']:(!empty($i['overdue'])?['Quá hạn','late']:($i['due_at']===null?['Chưa có hạn','none']:['Đang xử lý','doing']));
$wcArc=static function(int $done,int $doing,int $late):string{
    $tot=max(1,$done+$doing+$late);$r=46;$c=2*M_PI*$r;$off=0.0;$svg='<svg class="wc-donut" viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="'.$r.'" class="wc-donut__bg"/>';
    foreach(['done'=>$done,'doing'=>$doing,'late'=>$late] as$k=>$v){ if($v<=0)continue; $len=$c*$v/$tot; $svg.='<circle cx="60" cy="60" r="'.$r.'" class="wc-donut__seg wc-donut__seg--'.$k.'" stroke-dasharray="'.round(max(0,$len-1.5),2).' '.round($c,2).'" stroke-dashoffset="'.round(-$off,2).'" transform="rotate(-90 60 60)"/>'; $off+=$len; }
    return $svg.'</svg>';
};
?>
<link rel="stylesheet" href="<?= e(asset('css/work-calendar.css')) ?>">
<section class="work-calendar" data-work-calendar data-endpoint="<?= e(base_url('/work-calendar/events')) ?>" data-month="<?= e($calendarRange['month']) ?>">
  <header class="wc-head">
    <div class="wc-head__icon"><?= dss_ui_icon('calendar') ?></div>
    <div><h1><?= e(t('calendar.title')) ?></h1><p><?= e(t('calendar.subtitle')) ?></p></div>
  </header>

  <section class="wc-stats" aria-label="Tóm tắt công việc tháng">
    <article class="wc-stat"><span class="wc-stat__ico"><?= dss_ui_icon('clipboard') ?></span><div><small>Tổng công việc</small><strong><?= $wcTotal ?></strong></div></article>
    <article class="wc-stat wc-stat--done"><span class="wc-stat__ico"><?= dss_ui_icon('check') ?></span><div><small><?= e(t('calendar.completed')) ?></small><strong><?= $wcDone ?> <em>(<?= $wcPct($wcDone) ?>%)</em></strong></div></article>
    <article class="wc-stat wc-stat--doing"><span class="wc-stat__ico"><?= dss_ui_icon('clock') ?></span><div><small>Đang xử lý</small><strong><?= $wcDoing ?> <em>(<?= $wcPct($wcDoing) ?>%)</em></strong></div></article>
    <article class="wc-stat wc-stat--late"><span class="wc-stat__ico"><?= dss_ui_icon('alert-triangle') ?></span><div><small>Quá hạn</small><strong><?= $wcLate ?> <em>(<?= $wcPct($wcLate) ?>%)</em></strong></div></article>
    <article class="wc-stat wc-stat--chart">
      <div class="wc-donut-wrap"><?= $wcArc($wcDone,$wcDoing,$wcLate) ?><span><b><?= $wcTotal ?></b><small>công việc</small></span></div>
      <ul><li class="is-done"><i></i><?= e(t('calendar.completed')) ?><b><?= $wcPct($wcDone) ?>%</b></li><li class="is-doing"><i></i>Đang xử lý<b><?= $wcPct($wcDoing) ?>%</b></li><li class="is-late"><i></i>Quá hạn<b><?= $wcPct($wcLate) ?>%</b></li></ul>
    </article>
  </section>

  <form class="wc-filters" method="get" action="<?= e(base_url('/work-calendar')) ?>" data-calendar-filters>
    <input type="hidden" name="month" value="<?= e($calendarRange['month']) ?>" data-calendar-month>
    <label><span><?= e(t('calendar.task_type')) ?></span><select name="task_type">
      <option value=""><?= e(t('calendar.all_types')) ?></option>
      <option value="inspection_case"<?= $f['task_type']==='inspection_case'?' selected':'' ?>><?= e(t('calendar.inspection')) ?></option>
      <option value="recommendation_action"<?= $f['task_type']==='recommendation_action'?' selected':'' ?>><?= e(t('calendar.recommendation')) ?></option>
    </select></label>
    <label><span><?= e(t('common.fields.status')) ?></span><select name="status">
      <?php foreach(['open'=>'open','completed'=>'completed','cancelled'=>'cancelled','all'=>'all_statuses'] as$value=>$label): ?>
      <option value="<?= e($value) ?>"<?= $f['status']===$value?' selected':'' ?>><?= e(t('calendar.'.$label)) ?></option>
      <?php endforeach; ?>
    </select></label>
    <?php if((auth_user()['role']??'')==='bql'): ?><label><span><?= e(t('calendar.assignee')) ?></span><select name="assigned_to">
      <option value=""><?= e(t('calendar.all_assignees')) ?></option>
      <?php foreach($calendarOptions['assignees'] as$u): ?><option value="<?= (int)$u['id'] ?>"<?= $f['assigned_to']===(string)$u['id']?' selected':'' ?>><?= e($u['full_name']) ?></option><?php endforeach; ?>
    </select></label><?php endif; ?>
    <label><span><?= e(t('calendar.building')) ?></span><select name="building_id">
      <option value=""><?= e(t('calendar.all_buildings')) ?></option>
      <?php foreach($calendarOptions['buildings'] as$b): ?><option value="<?= (int)$b['id'] ?>"<?= $f['building_id']===(string)$b['id']?' selected':'' ?>><?= e($b['code'].' — '.$b['name']) ?></option><?php endforeach; ?>
    </select></label>
    <button class="btn btn--primary" type="submit"><?= dss_ui_icon('filter') ?><?= e(t('common.actions.filter')) ?></button>
  </form>

  <div class="wc-layout">
  <div class="wc-main">
  <div class="wc-toolbar">
    <div class="wc-nav">
      <button class="btn btn--secondary" type="button" data-calendar-prev aria-label="<?= e(t('calendar.previous')) ?>">← <span><?= e(t('calendar.previous')) ?></span></button>
      <button class="btn btn--secondary" type="button" data-calendar-today><?= e(t('calendar.today')) ?></button>
      <button class="btn btn--secondary" type="button" data-calendar-next><span><?= e(t('calendar.next')) ?></span> →</button>
    </div>
    <h2 data-calendar-title aria-live="polite"></h2>
    <div class="wc-switch" aria-label="<?= e(t('calendar.view_mode')) ?>">
      <button type="button" class="is-active" data-calendar-view="month" aria-pressed="true"><?= e(t('calendar.month')) ?></button>
      <button type="button" data-calendar-view="list" aria-pressed="false"><?= e(t('calendar.list')) ?></button>
    </div>
  </div>

  <p class="wc-message" data-calendar-message hidden></p>
  <section class="wc-month" data-calendar-month-view aria-label="<?= e(t('calendar.month_view')) ?>">
    <div class="wc-weekdays" aria-hidden="true"><?php foreach(['mon','tue','wed','thu','fri','sat','sun']as$day): ?><span><?= e(t('calendar.'.$day)) ?></span><?php endforeach; ?></div>
    <div class="wc-grid" data-calendar-grid></div>
  </section>
  <section class="wc-list" data-calendar-list-view hidden aria-label="<?= e(t('calendar.list_view')) ?>"></section>

  </div>
  <aside class="wc-side">
    <section class="wc-card wc-flow" aria-label="Quy trình xử lý công việc">
      <h2><?= dss_ui_icon('settings') ?> Quy trình xử lý</h2>
      <ol>
        <li><span><?= dss_ui_icon('alert') ?></span><b><?= $wcTotal ?></b><small>Phát sinh</small></li>
        <li><span><?= dss_ui_icon('search') ?></span><b><?= $wcInspectOpen ?></b><small>Kiểm tra</small></li>
        <li class="is-amber"><span><?= dss_ui_icon('settings') ?></span><b><?= $wcActionOpen ?></b><small>Xử lý</small></li>
        <li class="is-green"><span><?= dss_ui_icon('check') ?></span><b><?= $wcDone ?></b><small>Hoàn tất</small></li>
      </ol>
    </section>
    <section class="wc-card wc-focus" aria-labelledby="wc-focus-title">
      <h2 id="wc-focus-title"><?= dss_ui_icon('calendar') ?> Cần làm tiếp <small>(<?= e(date('d/m/Y',strtotime($wcToday))) ?>)</small><span class="wc-count"><?= count($wcOpen) ?></span></h2>
      <?php if($wcFocus===[]): ?><p class="wc-ok"><?= dss_ui_icon('check') ?> Không còn việc đang mở.</p><?php else: ?>
      <ul>
        <?php foreach($wcFocus as$i): [$stLabel,$stKey]=$wcStatusLabel($i); $isInspect=$i['source_type']==='inspection_case'; ?>
        <li><a href="<?= e((string)$i['task_url']) ?>">
          <span class="wc-focus__ico wc-focus__ico--<?= $isInspect?'inspect':'action' ?>"><?= dss_ui_icon($isInspect?'search':'lightbulb') ?></span>
          <span class="wc-focus__txt"><b><?= e(trim(($i['apartment_code']??'')!==''?$i['apartment_code']:($i['building_code']??''))) ?> · <?= e($isInspect?t('calendar.inspection'):t('calendar.recommendation')) ?></b><small title="<?= e((string)$i['title']) ?>"><?= e((string)$i['title']) ?></small></span>
          <span class="wc-pill wc-pill--<?= e($stKey) ?>"><?= e($stLabel) ?></span>
        </a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
    <section class="wc-card wc-progress" aria-label="Tiến độ tháng">
      <h2><?= dss_ui_icon('target') ?> Tiến độ tháng <b><?= $wcDone ?> / <?= $wcTotal ?> (<?= $wcPct($wcDone) ?>%)</b></h2>
      <div class="wc-progress__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $wcPct($wcDone) ?>"><span style="width:<?= $wcPct($wcDone) ?>%"></span></div>
    </section>
  <section class="wc-unscheduled" aria-labelledby="wc-unscheduled-title">
    <header><div><h2 id="wc-unscheduled-title"><?= e(t('calendar.unscheduled')) ?></h2><p><?= e(t('calendar.unscheduled_help')) ?></p></div><span data-unscheduled-count></span></header>
    <div class="wc-unscheduled__list" data-calendar-unscheduled></div>
  </section>
  </aside>
  </div>

  <script type="application/json" data-calendar-feed><?= $feedJson ?></script>
</section>

<div class="wc-modal" data-calendar-modal hidden>
  <div class="wc-modal__backdrop" data-calendar-close></div>
  <section class="wc-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="wc-modal-title">
    <button class="wc-modal__close" type="button" data-calendar-close aria-label="<?= e(t('common.actions.close')) ?>">×</button>
    <span class="wc-type" data-modal-type></span><h2 id="wc-modal-title" data-modal-title></h2>
    <dl><div><dt><?= e(t('calendar.assignee')) ?></dt><dd data-modal-assignee></dd></div><div><dt><?= e(t('common.fields.status')) ?></dt><dd data-modal-status></dd></div><div><dt><?= e(t('calendar.due')) ?></dt><dd data-modal-due></dd></div><div><dt><?= e(t('calendar.location')) ?></dt><dd data-modal-location></dd></div></dl>
    <a class="btn btn--primary" data-modal-link href="#"><?= e(t('calendar.view_task')) ?> →</a>
  </section>
</div>
<script src="<?= e(asset('js/work-calendar.js')) ?>" defer></script>