<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\AuditLogger;
use App\Core\BaseController;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Session;
use App\Services\AiUtilityReportService;
use App\Services\UtilityReportService;
use Throwable;
class ReportController extends BaseController
{
 public function utility():void
 {
  $service=new UtilityReportService();$report=$service->build($this->reportFilters(),$this->visibility());$ai=null;$aiId=Request::queryString('ai_report_id');
  if($aiId!==''&&ctype_digit($aiId)&&can('reports.ai_view'))$ai=(new AiUtilityReportService())->find((int)$aiId,auth_user());
  $this->view('reports.utility_ai',['title'=>t('page.reports'),'r'=>$report,'options'=>$service->options((int)$report['filters']['building_id']?:null),'aiReport'=>$ai]);
 }
 public function analyze():void
 {
  $filters=[];foreach(['period_id','building_id','zone_id','apartment','utility_type']as$key)$filters[$key]=Request::postString($key);
  $last=(int)Session::get('utility_ai_requested_at',0);if(time()-$last<8){Flash::info('Yêu cầu đang được xử lý hoặc vừa hoàn tất. Vui lòng không bấm lặp.');$this->redirect(path_with('/reports/utility',$filters));}
  Session::put('utility_ai_requested_at',time());
  try{$id=(new AiUtilityReportService())->create($filters,$this->visibility(),auth_user());AuditLogger::log('CREATE_AI_UTILITY_REPORT','ai_utility_report',(string)$id,null,['filters'=>$filters]);$this->redirect(path_with('/reports/utility',$filters+['ai_report_id'=>$id]));}
  catch(Throwable $e){ /* M-05: chỉ hiện thông báo nghiệp vụ soạn sẵn (RuntimeException gốc / ValidationException); lỗi kỹ thuật (PDO, mạng…) → thông báo chung, chi tiết ghi log */ $friendly=$e instanceof \App\Core\ValidationException||get_class($e)===\RuntimeException::class; if(!$friendly)error_log('[ai-utility-report] '.get_class($e).': '.$e->getMessage()); Flash::error($friendly?mb_substr($e->getMessage(),0,300):'Không tạo được phân tích AI lúc này. Vui lòng thử lại sau hoặc liên hệ quản trị.');$this->redirect(path_with('/reports/utility',$filters));}
 }
 public function export():void
 {
  $service=new UtilityReportService();$report=$service->build($this->reportFilters(),$this->visibility());$csv=$service->csv($report);AuditLogger::log('EXPORT_UTILITY_REPORT','billing_period',(string)($report['period']['id']??''),null,['filters'=>$report['filters'],'rows'=>count($report['rows']),'with_names'=>$report['show']['names']]);$code=str_replace('/','-',(string)($report['period']['period_code']??'khong-co-ky'));header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename=bao-cao-tien-ich-'.$code.'.csv');header('X-Content-Type-Options: nosniff');echo$csv;exit;
 }
 private function reportFilters():array{return$this->filters(['period_id','building_id','zone_id','apartment','utility_type']);}
 private function visibility():array{return['cost'=>can('billing.view'),'names'=>can('residents.view')];}
}
