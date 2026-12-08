<?php
$current=null;foreach($modules as$module){if(preg_match($module[0],$path)){$current=$module;break;}}
if($current!==null):
$tabs=array_values(array_filter($current[3],static fn($tab)=>can($tab[0])));
$taskModule=(bool)preg_match('#^/(work-calendar|alerts|reading-approvals|periods/[0-9]+/(approvals|billing/approvals)|payments/review)#',$path);
$showTaskBreadcrumb=$taskModule && !(bool)preg_match('#^/(?:alerts|work-calendar)(?:/|$)#',$path);
$icons=[
 'work_calendar.view'=>'calendar','alerts.view'=>'alert','meter_readings.approve'=>'check','billing.approve'=>'receipt','payments.view'=>'credit-card',
 'targets.view'=>'target','comparisons.view'=>'chart-bars','baselines.view'=>'gauge',
 'buildings.view'=>'building','zones.view'=>'map','apartments.view'=>'house','meters.view'=>'meter'
];
?>
<?php
$subtitles=['clipboard'=>'Quản lý cảnh báo, phê duyệt số liệu và các công việc cần xử lý trong kỳ','chart'=>'Theo dõi mục tiêu, so sánh tiêu thụ và quản lý mức chuẩn (baseline)','building'=>'Danh mục tòa nhà, khu, căn hộ và công tơ'];
?>
<link rel='stylesheet' href='<?= e(asset('css/page-overview.css')) ?>'>
<section class='subsystem-shell subsystem-shell--banner<?= $taskModule?' subsystem-shell--tasks':'' ?>' aria-labelledby='subsystem-title'>
 <?php if($showTaskBreadcrumb): ?><div class='subsystem-breadcrumb'><a href='<?= e(base_url('/dashboard')) ?>'><?= e(t('menu.dashboard')) ?></a><span aria-hidden='true'>/</span><span><?= e($current[1]) ?></span></div><?php endif; ?>
 <div class='subsystem-shell__heading'><span class='subsystem-shell__icon'><?= dss_ui_icon($current[2]) ?></span><div><h1 id='subsystem-title'><?= e($current[1]) ?></h1><?php if(isset($subtitles[$current[2]])&&locale()==='vi'): ?><p class='subsystem-shell__sub'><?= e($subtitles[$current[2]]) ?></p><?php endif; ?></div>
 <svg class='subsystem-shell__art' viewBox='0 0 420 110' aria-hidden='true' focusable='false'><path d='M0 100 Q90 80 170 92 T420 84 V110 H0Z' fill='#e4f0fc'/><path d='M40 70 C120 20 220 10 320 40' stroke='#bcd6f2' stroke-width='2' fill='none' stroke-dasharray='4 5'/><g fill='#d6e7fa' stroke='#b6d1ef' stroke-width='1.5'><rect x='238' y='44' width='30' height='60' rx='2'/><rect x='272' y='26' width='38' height='78' rx='2'/><rect x='314' y='52' width='28' height='52' rx='2'/><rect x='346' y='36' width='34' height='68' rx='2'/></g><g fill='#ffffff' opacity='.9'><rect x='279' y='34' width='6' height='6'/><rect x='292' y='34' width='6' height='6'/><rect x='279' y='48' width='6' height='6'/><rect x='292' y='48' width='6' height='6'/><rect x='353' y='44' width='6' height='6'/><rect x='366' y='44' width='6' height='6'/><rect x='244' y='52' width='6' height='6'/><rect x='256' y='52' width='6' height='6'/></g><g fill='#9fd3a5'><circle cx='228' cy='96' r='9'/><circle cx='392' cy='94' r='10'/><circle cx='402' cy='98' r='7'/></g><circle cx='150' cy='38' r='16' fill='#fff' stroke='#bcd6f2' stroke-width='2'/><path d='M152 28l-8 12h6l-2 9 8-12h-6z' fill='#2f6fd6'/><circle cx='214' cy='24' r='13' fill='#fff' stroke='#bcd6f2' stroke-width='2'/><path d='M214 16c-4 6-6 8-6 11a6 6 0 0012 0c0-3-2-5-6-11z' fill='#17a89a'/></svg></div>
 <?php if(count($tabs)>1): ?><nav class='subsystem-tabs' aria-label='<?= e($current[1]) ?>'>
 <?php foreach($tabs as$tab):$active=(bool)preg_match($tab[3],$path);?><a href='<?= e(base_url($tab[1])) ?>' class='subsystem-tabs__link<?= $active?' is-active':'' ?>'<?= $active?' aria-current=page':'' ?>><?php if(isset($icons[$tab[0]])): ?><?= dss_ui_icon($icons[$tab[0]]) ?><?php endif; ?><span><?= e($tab[2]) ?></span></a><?php endforeach; ?>
 </nav><?php endif; ?>
</section>
<?php endif; ?>
