<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Request;
use App\Core\ValidationException;
use App\Services\WorkCalendarService;

final class WorkCalendarController extends BaseController
{
    public function index(): void
    {
        $service=new WorkCalendarService();
        $range=$service->monthRange(Request::queryString('month'));
        $input=$this->inputFilters()+['start'=>$range['start'],'end'=>$range['end']];
        try{$feed=$service->feed($input,auth_user());}
        catch(ValidationException){$range=$service->monthRange('');$feed=$service->feed($this->inputFilters()+['start'=>$range['start'],'end'=>$range['end']],auth_user());}
        $this->view('work_calendar.index',[
            'title'=>t('calendar.title'),'calendarFeed'=>$feed,'calendarRange'=>$range,
            'calendarOptions'=>$service->options(auth_user()),
        ]);
    }

    public function events(): void
    {
        try{$this->json((new WorkCalendarService())->feed($this->inputFilters()+[
            'start'=>Request::queryString('start'),'end'=>Request::queryString('end'),
        ],auth_user()));}
        catch(ValidationException $e){$this->json(['error'=>$e->getMessage()],422);}
        catch(\Throwable $e){error_log('[work-calendar] '.$e->getMessage());$this->json(['error'=>t('calendar.load_error')],500);}
    }

    private function inputFilters(): array
    {
        return [
            'task_type'=>Request::queryString('task_type'),'status'=>Request::queryString('status','open'),
            'assigned_to'=>Request::queryString('assigned_to'),'building_id'=>Request::queryString('building_id'),
        ];
    }
}