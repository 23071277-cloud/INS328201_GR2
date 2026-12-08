<?php
declare(strict_types=1);
namespace App\Repositories;
use App\Core\BaseRepository;
use App\Core\Schema;
use PDOException;

final class InspectionAssignmentNotificationRepository extends BaseRepository
{
    protected string $table = 'inspection_assignment_notifications';

    public function insertEvent(array $data): ?int
    {
        try { return $this->insertRow($data); }
        catch (PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) return null;
            throw $e;
        }
    }

    /** L-02: cảnh báo cấp tòa nhà không có căn hộ → lấy tòa từ alerts.building_id (nếu DB đã có cột). */
    private function buildingRef(): string
    {
        return Schema::hasColumn('alerts', 'building_id') ? 'COALESCE(ap.building_id, al.building_id)' : 'ap.building_id';
    }

    public function inspectionTask(int $id): ?array
    {
        $rows = $this->fetchAllQuery(
            'SELECT c.id, c.content, c.assigned_to, c.created_by, c.created_at, u.full_name recipient_name, u.email recipient_email,
                    al.id alert_id, al.utility_type, bp.period_code, ap.code apartment_code, b.code building_code, m.meter_code, c.due_at
             FROM inspection_cases c JOIN users u ON u.id=c.assigned_to JOIN alerts al ON al.id=c.alert_id
             JOIN billing_periods bp ON bp.id=al.billing_period_id LEFT JOIN apartments ap ON ap.id=al.apartment_id
             LEFT JOIN buildings b ON b.id=' . $this->buildingRef() . ' LEFT JOIN meters m ON m.id=al.meter_id
             WHERE c.id=:id LIMIT 1', ['id' => $id]
        );
        return $rows[0] ?? null;
    }

    public function recommendationTask(int $id): ?array
    {
        $rows = $this->fetchAllQuery(
            'SELECT a.id, a.content, a.assigned_to, a.created_by, a.created_at, a.due_at,
                    u.full_name recipient_name, u.email recipient_email, al.id alert_id, al.utility_type,
                    bp.period_code, ap.code apartment_code, b.code building_code, m.meter_code
             FROM recommendation_actions a JOIN users u ON u.id=a.assigned_to
             JOIN recommendation_decisions d ON d.id=a.recommendation_decision_id
             LEFT JOIN recommendations r ON r.id=d.recommendation_id
             LEFT JOIN recommendation_revisions rr ON rr.id=d.recommendation_revision_id
             JOIN alerts al ON al.id=COALESCE(r.alert_id,rr.alert_id) JOIN billing_periods bp ON bp.id=al.billing_period_id
             LEFT JOIN apartments ap ON ap.id=al.apartment_id LEFT JOIN buildings b ON b.id=' . $this->buildingRef() . '
             LEFT JOIN meters m ON m.id=al.meter_id WHERE a.id=:id LIMIT 1', ['id' => $id]
        );
        return $rows[0] ?? null;
    }
}
