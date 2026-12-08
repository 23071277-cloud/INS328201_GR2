<?php
declare(strict_types=1);
namespace App\Repositories;
use App\Core\BaseRepository;
final class AiUtilityReportRepository extends BaseRepository
{
 protected string $table='ai_utility_reports';
 public function latestForUser(int $id,int $userId):?array
 {
  $rows=$this->fetchAllQuery('SELECT r.*,u.full_name creator_name FROM ai_utility_reports r JOIN users u ON u.id=r.created_by WHERE r.id=:id AND r.created_by=:uid LIMIT 1',['id'=>$id,'uid'=>$userId]);
  return $rows[0]??null;
 }
 public function recentDuplicate(int $userId,string $fingerprint):?array
 {
  $rows=$this->fetchAllQuery('SELECT * FROM ai_utility_reports WHERE created_by=:uid AND fingerprint=:fp AND status IN (\'pending\',\'completed\') AND created_at>=DATE_SUB(NOW(),INTERVAL 2 MINUTE) ORDER BY id DESC LIMIT 1',['uid'=>$userId,'fp'=>$fingerprint]);
  return $rows[0]??null;
 }
}
