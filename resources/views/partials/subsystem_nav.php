<?php
$path=parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)?:'/';
$base=rtrim((string)parse_url((string)config('app.url',''),PHP_URL_PATH),'/');
foreach([$base,(string)preg_replace('#/public$#','',$base)]as$prefix){if($prefix!==''&&str_starts_with($path,$prefix)){$path=substr($path,strlen($prefix))?:'/';break;}}
$modules=[
 ['#^/(work-calendar|alerts|reading-approvals|periods/[0-9]+/(approvals|billing/approvals)|payments/review)#',t('menu.groups.tasks'),'clipboard',[
  ['work_calendar.view','/work-calendar',t('menu.work_calendar'),'#/work-calendar#'],
  ['alerts.view','/alerts',t('menu.alerts'),'#/alerts#'],
  ['meter_readings.approve','/reading-approvals',t('menu.approve_readings'),'#^/(reading-approvals|periods/[0-9]+/approvals)$#'],
  ['billing.approve','/periods',t('menu.approve_bills'),'#^/periods/[0-9]+/billing/approvals$#'],
  ['payments.view','/payments/review',t('menu.payment_review'),'#/payments/review#']]],
 ['#^/(targets|comparisons|baselines|alert-rules)#',t('menu.groups.analytics'),'chart',[
  ['targets.view','/targets',t('menu.targets'),'#/targets#'],['comparisons.view','/comparisons',t('menu.comparisons'),'#/comparisons#'],['baselines.view','/baselines',t('menu.baselines'),'#/baselines#']]],
 ['#^/(buildings|zones|apartments|meters)#',t('menu.groups.catalog'),'building',[
  ['buildings.view','/buildings',t('menu.buildings'),'#/buildings#'],['zones.view','/zones',t('menu.zones'),'#/zones#'],['apartments.view','/apartments',t('menu.apartments'),'#/apartments#'],['meters.view','/meters',t('menu.meters'),'#/meters#']]],
];
require __DIR__.'/_subsystem_nav_render.php';
