<?php
declare(strict_types=1);
namespace App\Services;
use App\Core\BaseService;
use App\Repositories\InspectionAssignmentNotificationRepository;
use Throwable;

final class InspectionAssignmentEmailService extends BaseService
{
 private InspectionAssignmentNotificationRepository $repo; private EmailService $mailer;
 public function __construct(?EmailService $mailer=null){$this->repo=new InspectionAssignmentNotificationRepository();$this->mailer=$mailer??new EmailService();}
 public function sendInspection(int $id):array{return $this->send('inspection',$id);}
 public function sendRecommendationAction(int $id):array{return $this->send('recommendation',$id);}
 private function send(string $kind,int $taskId):array
 {
  try{
   $task=$kind==='inspection'?$this->repo->inspectionTask($taskId):$this->repo->recommendationTask($taskId);
   if(!$task)return ['status'=>'failed','error'=>'Task not found.'];
   $content=$this->render($task,$kind);$email=strtolower(trim((string)($task['recipient_email']??'')));
   $valid=filter_var($email,FILTER_VALIDATE_EMAIL)!==false&&!preg_match('/[\r\n]/',$email);
   $id=$this->transaction($this->repo,function()use($kind,$taskId,$task,$content,$email,$valid):?int{return $this->repo->insertEvent([
    'inspection_case_id'=>$kind==='inspection'?$taskId:null,'recommendation_action_id'=>$kind==='recommendation'?$taskId:null,
    'assignment_revision'=>1,'assigned_to'=>(int)$task['assigned_to'],'recipient_email'=>$valid?$email:null,
    'recipient_name'=>mb_substr((string)$task['recipient_name'],0,150),'subject'=>$content['subject'],
    'body_html'=>$content['html'],'body_text'=>$content['text'],'transport'=>$this->mailer->driver(),
    'status'=>$valid?'pending':'failed','last_error'=>$valid?null:'Assigned account has no valid email.','created_by'=>$this->actorId(),
   ]);});
   if($id===null)return ['status'=>'duplicate','error'=>null];
   if(!$valid)return ['status'=>'failed','error'=>'Assigned account has no valid email.'];
   try{$this->mailer->send($email,(string)$task['recipient_name'],$content['subject'],$content['html'],$content['text'],$this->images());
    $this->repo->updateById($id,['status'=>'sent','sent_at'=>date('Y-m-d H:i:s'),'last_error'=>null]);return ['status'=>'sent','error'=>null];
   }catch(EmailTransportException $e){$error=EmailService::sanitize($e->getMessage());$this->repo->updateById($id,['status'=>'failed','last_error'=>$error]);return ['status'=>'failed','error'=>$error];}
  }catch(Throwable $e){error_log('[assignment-email] '.EmailService::sanitize($e->getMessage()));return ['status'=>'failed','error'=>'Assignment notification could not be prepared.'];}
 }
 private function render(array $task,string $kind):array
 {
  $label=$kind==='inspection'?'Kiem tra canh bao':'Thuc hien khuyen nghi';
  $location=trim(implode(' - ',array_filter([(string)($task['building_code']??''),(string)($task['apartment_code']??'')])));
  $data=['name'=>(string)$task['recipient_name'],'task_label'=>$label,'content'=>(string)$task['content'],'alert_id'=>(int)$task['alert_id'],
   'period'=>(string)$task['period_code'],'location'=>$location?:'-','meter'=>(string)($task['meter_code']??'')?:'-',
   'utility'=>label_source('utility_type',(string)$task['utility_type']),'due_at'=>(string)($task['due_at']??'')?:'Theo dieu phoi cua BQL',
   'task_url'=>base_url('/alerts/'.(int)$task['alert_id']),'header_src'=>'cid:header-visual'];
  $subject='[Energy DSS] Nhiem vu moi: '.$label.' - '.$data['location'];ob_start();require BASE_PATH.'/resources/views/emails/inspection_assignment.php';$html=(string)ob_get_clean();
  $text=implode(PHP_EOL,['Xin chao '.$data['name'].',','','Nhiem vu moi: '.$label,'Noi dung: '.$data['content'],'Canh bao: #'.$data['alert_id'],
   'Vi tri: '.$data['location'],'Ky: '.$data['period'],'Loai: '.$data['utility'],'Cong to: '.$data['meter'],'Han xu ly: '.$data['due_at'],'','Xem nhiem vu: '.$data['task_url']]);
  return ['subject'=>mb_substr($subject,0,250),'html'=>$html,'text'=>$text];
 }
 private function images():array{$path=BASE_PATH.'/'.(string)config('email_images.header-visual');return is_file($path)?['header-visual'=>$path]:[];}
}
