<?php
/** Hybrid v2 offline icon renderer — presentation only, no route or business logic. */
if (!function_exists('dss_ui_icon')) {
    function dss_ui_icon(string $name, string $extraClass = ''): string {
        $allowed = ['bolt','dashboard','building','house','calendar','gauge','meter','alert','alert-triangle','lightbulb','target','chart','chart-bars','users','user','credit-card','calculator','receipt','file','file-check','edit','settings','check','clipboard','search','filter','arrow-right','chevron-down','chevron-right','menu','help','globe','logout','mail','message','parking','ruler','map','clock','info','upload','download','droplet'];
        if (!in_array($name, $allowed, true)) $name = 'dashboard';
        $class = 'ui-icon' . ($extraClass === '' ? '' : ' ' . preg_replace('/[^a-zA-Z0-9_ -]/', '', $extraClass));
        return '<svg class="' . e($class) . '" width="19" height="19" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><use href="' . e(asset('img/hybrid-v2-icons.svg')) . '#' . e($name) . '"></use></svg>';
    }
}
