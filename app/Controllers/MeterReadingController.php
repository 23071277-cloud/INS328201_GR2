<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\BaseController;
use App\Core\Flash;
use App\Core\AuditLogger;
use App\Core\ValidationException;
use App\Repositories\BillingPeriodRepository;
use App\Repositories\MeterReadingPeriodOverviewRepository;
use App\Repositories\DashboardRepository;
use App\Services\BillingPeriodService;
use App\Services\MeterReadingService;
use App\Services\ZoneService;

/**
 * FN-04.02 Nhập tay
 * FN-04.07 Sửa
 * FN-04.09 Tra cứu & chi tiết chỉ số
 */
class MeterReadingController extends BaseController
{
    private MeterReadingService $service;
    private BillingPeriodService $periods;

    public function __construct()
    {
        $this->service = new MeterReadingService();
        $this->periods = new BillingPeriodService();
    }

    public function index(): void
    {
        $filters = $this->indexFilters();

        $this->view('readings.index', [
            'title' => t('page.readings'),
            'filters' => $filters,
            'pager' => $this->service->list(
                $filters,
                $this->currentPage(),
                (int) $filters['per_page'],
                $filters['sort']
            ),
            'periodOptions' => $this->periods->options(),
            'buildingOptions' =>
                (new DashboardRepository())->buildings(),
            'zoneOptions' =>
                (new ZoneService())->options(false),
        ]);
    }

    /**
     * H-02: xuất CSV đúng bộ lọc + sắp xếp của trang danh sách. Dùng lại MeterReadingService::list()
     * nên vai trò nào cũng chỉ nhận đúng các dòng/cột đã thấy trên màn hình. Ghi audit mỗi lần xuất.
     */
    public function export(): void
    {
        $filters = $this->indexFilters();
        $export = $this->service->exportCsv($filters, $filters['sort']);
        AuditLogger::log('EXPORT_METER_READINGS', 'meter_reading', null, null, [
            'filters' => array_diff_key($filters, ['per_page' => true]),
            'rows' => $export['rows'],
            'truncated' => $export['truncated'],
        ]);
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=chi-so-cong-to-' . date('Ymd-His') . '.csv');
        header('X-Content-Type-Options: nosniff');
        echo $export['csv'];
        exit;
    }

    /** Bộ lọc + sắp xếp + cỡ trang của trang danh sách (dùng chung cho index và export). */
    private function indexFilters(): array
    {
        $filters = $this->filters([
            'period_id',
            'building_id',
            'zone_id',
            'q',
            'meter_code',
            'utility_type',
            'status',
            'source',
            'sort',
            'per_page'
        ]);

        // Bổ sung tham số sắp xếp và phân trang mà view đang dùng.
        // Giới hạn giá trị hợp lệ trước khi truyền vào Service.
        $sortChoices = [
            'period_desc',
            'period_asc',
            'apartment',
            'consumption_desc',
            'consumption_asc',
            'entry_desc'
        ];

        $filters['sort'] = in_array(
            $filters['sort'],
            $sortChoices,
            true
        )
            ? $filters['sort']
            : 'period_desc';

        $filters['per_page'] = in_array(
            $filters['per_page'],
            ['10', '20', '50'],
            true
        )
            ? $filters['per_page']
            : '20';

        return $filters;
    }

    /**
     * Chọn kỳ và hiển thị thống kê thực tế.
     * GET open=1 chỉ điều hướng, không ghi dữ liệu.
     */
    public function enter(): void
    {
        $periods = $this->periods->options();
        $filters = $this->filters(['period_id', 'open']);
        $selectedPeriod = null;

        if (ctype_digit($filters['period_id'])) {
            foreach ($periods as $candidate) {
                if (
                    (int) $candidate['id']
                    === (int) $filters['period_id']
                ) {
                    $selectedPeriod = $candidate;
                    break;
                }
            }
        }

        // Mở worklist nhập chỉ số theo kỳ thật.
        if ($filters['open'] === '1') {
            if (
                $selectedPeriod !== null
                && BillingPeriodRepository::acceptsReadings(
                    $selectedPeriod
                )
            ) {
                $this->redirect(
                    '/periods/'
                    . (int) $selectedPeriod['id']
                    . '/readings/create'
                );
            }

            Flash::error(
                'Chỉ có thể nhập chỉ số trong kỳ đang Mở hoặc Mở lại.'
            );

            $this->redirect('/readings/input');
        }

        // Kỳ được chọn, hoặc kỳ đang mở gần nhất.
        $featured = $selectedPeriod;

        if ($featured === null) {
            foreach ($periods as $candidate) {
                if (
                    BillingPeriodRepository::acceptsReadings(
                        $candidate
                    )
                ) {
                    $featured = $candidate;
                    break;
                }
            }
        }

        $featured ??= $periods[0] ?? null;

        // Lấy dữ liệu thực bằng repository sẵn có.
        $periodRepository = new BillingPeriodRepository();

        $recent = array_slice($periods, 0, 6);
        $statsByPeriod = [];

        foreach ($recent as $candidate) {
            $id = (int) $candidate['id'];

            $statsByPeriod[$id] =
                $periodRepository->stats($id);
        }

        if (
            $featured !== null
            && !isset(
                $statsByPeriod[(int) $featured['id']]
            )
        ) {
            $statsByPeriod[(int) $featured['id']] =
                $periodRepository->stats(
                    (int) $featured['id']
                );
        }

        // Ngày nhập thật từ meter_readings.created_at.
        $timeline = $featured === null
            ? []
            : (new MeterReadingPeriodOverviewRepository())
                ->dailyEntryCounts(
                    (int) $featured['id']
                );

        $this->view('readings.select_period', [
            'title' => 'Chọn kỳ nhập chỉ số',
            'periods' => $periods,
            'selectedPeriod' => $selectedPeriod,
            'featuredPeriod' => $featured,
            'recentPeriods' => $recent,
            'statsByPeriod' => $statsByPeriod,
            'dailyEntries' => $timeline,
        ]);
    }

    /**
     * Nhập tay theo danh sách công tơ của kỳ.
     * Giữ nguyên nghiệp vụ hiện tại.
     */
    public function create(string $id): void
    {
        $period = $this->periods->find(
            $this->routeId($id)
        ) ?? $this->notFound();

        $query = $this->filters([
            'meter_id',
            'q',
            'status',
            'utility'
        ]);

        $worklist = $this->service->worklist($period);

        $submitAllDraftCount =
            $this->service->draftCountForPeriod(
                (int) $period['id']
            );

        $meterId = ctype_digit($query['meter_id'])
            ? (int) $query['meter_id']
            : 0;

        if (
            $meterId === 0
            && $query['meter_id'] === ''
        ) {
            $meterId = $this->service
                ->nextPendingMeterId($period, 0) ?? 0;
        }

        $context = $meterId > 0
            ? $this->service->entryContext(
                (int) $period['id'],
                $meterId
            )
            : null;

        $this->view('readings.create', [
            'title' => 'Nhập chỉ số — kỳ '
                . $period['period_code'],
            'period' => $period,
            'worklist' => $worklist,
            'submitAllDraftCount' => $submitAllDraftCount,
            'context' => $context,
            'listFilters' => $this->listFilters($query),
            'doneAll' => $query['meter_id'] === 'none',
            'form' => Flash::pullFormState(),
        ]);
    }

    public function store(string $id): void
    {
        $periodId = $this->routeId($id);

        $input = $this->only([
            'meter_id',
            'current_reading',
            'note',
            'anomaly_reason'
        ]);

        $meterId = ctype_digit(
            (string) $input['meter_id']
        )
            ? (int) $input['meter_id']
            : 0;

        $keep = $this->listFilters(
            $this->only(['q', 'status', 'utility'])
        );

        $page = static function (
            array $extra
        ) use ($periodId, $keep): string {
            $query = array_filter(
                $keep + $extra,
                static fn ($v): bool =>
                    $v !== '' && $v !== null
            );

            return "/periods/{$periodId}/readings/create"
                . (
                    $query === []
                    ? ''
                    : '?' . http_build_query($query)
                );
        };

        try {
            $result = $this->service->create(
                $periodId,
                $meterId,
                $input
            );
        } catch (ValidationException $e) {
            $this->backWithErrors(
                $meterId > 0
                    ? $page(['meter_id' => $meterId])
                    : $page([]),
                $e,
                $input
            );
        }

        Flash::success(
            'Đã lưu chỉ số Nháp. Tiêu thụ CL = '
            . format_decimal($result['consumption'])
            . '. Gửi BQL duyệt khi đã kiểm tra xong.'
        );

        if ($this->only(['next'])['next'] === '1') {
            $period = $this->periods->find(
                $periodId
            );

            $next = $period !== null
                ? $this->service->nextPendingMeterId(
                    $period,
                    $meterId
                )
                : null;

            $this->redirect(
                $page([
                    'meter_id' => $next ?? 'none'
                ])
            );
        }

        $this->redirect(
            $page(['meter_id' => $meterId])
        );
    }

    public function submitAll(string $id): void
    {
        $periodId = $this->routeId($id);

        $filters = $this->listFilters(
            $this->only(['q', 'status', 'utility'])
        );

        $query = array_filter(
            $filters,
            static fn ($value): bool => $value !== ''
        );

        $redirectTo = '/periods/'
            . $periodId
            . '/readings/create'
            . (
                $query === []
                ? ''
                : '?' . http_build_query($query)
            );

        try {
            $result = $this->service
                ->submitAllDrafts($periodId);
        } catch (ValidationException $e) {
            Flash::error($e->getMessage());
            $this->redirect($redirectTo);
        }

        Flash::success(sprintf(
            'Gửi duyệt tất cả hoàn tất: %d thành công, %d bỏ qua, %d không hợp lệ.',
            $result['submitted'],
            $result['skipped'],
            $result['failed']
        ));

        foreach ($result['details'] as $detail) {
            if ($detail['result'] === 'submitted') {
                continue;
            }

            $message = $detail['meter']
                . ': '
                . $detail['reason'];

            if ($detail['result'] === 'failed') {
                Flash::error($message);
            } else {
                Flash::info($message);
            }
        }

        $this->redirect($redirectTo);
    }

    /**
     * Bộ lọc worklist hợp lệ.
     * Whitelist để giữ qua redirect.
     */
    private function listFilters(array $raw): array
    {
        $q = trim(
            (string) ($raw['q'] ?? '')
        );

        return [
            'q' => mb_substr($q, 0, 100),
            'status' => array_key_exists(
                (string) ($raw['status'] ?? ''),
                config('readings.worklist_status')
            )
                ? (string) $raw['status']
                : '',
            'utility' => in_array(
                $raw['utility'] ?? '',
                ['dien', 'nuoc'],
                true
            )
                ? (string) $raw['utility']
                : '',
        ];
    }

    public function show(string $id): void
    {
        $reading = $this->service->detail(
            $this->routeId($id)
        ) ?? $this->notFound();

        $this->view('readings.show', [
            'title' => 'Chỉ số #' . $reading['id'],
            'reading' => $reading
        ]);
    }

    public function edit(string $id): void
    {
        $reading = $this->service->find(
            $this->routeId($id)
        ) ?? $this->notFound();

        if (
            !BillingPeriodRepository::acceptsReadings([
                'status' => $reading['period_status'] ?? null
            ])
        ) {
            Flash::error(
                $reading['period_status'] === 'da_khoa'
                    ? 'Kỳ đã khóa, không thể thay đổi chỉ số.'
                    : 'Kỳ này không cho phép thay đổi chỉ số.'
            );

            $this->redirect(
                '/readings/' . $reading['id']
            );
        }

        if (!$this->service->canEdit($reading)) {
            Flash::error(
                'Bạn không có quyền điều chỉnh chỉ số này.'
            );

            $this->redirect(
                '/readings/' . $reading['id']
            );
        }

        $this->view('readings.edit', [
            'title' => 'Sửa chỉ số #' . $reading['id'],
            'reading' => $reading,
            'form' => Flash::pullFormState(),
        ]);
    }

    public function update(string $id): void
    {
        $readingId = $this->routeId($id);

        $input = $this->only([
            'current_reading',
            'note',
            'anomaly_reason',
            'version_token'
        ]);

        try {
            $changed = $this->service->update(
                $readingId,
                $input
            );
        } catch (ValidationException $e) {
            $this->backWithErrors(
                "/readings/{$readingId}/edit",
                $e,
                $input
            );
        }

        if ($changed) {
            $updated = $this->service->find(
                $readingId
            );

            Flash::success(
                ($updated['state'] ?? '') === 'draft'
                    ? 'Đã cập nhật Nháp. Gửi BQL duyệt khi đã kiểm tra xong.'
                    : 'Đã cập nhật chỉ số. Bản ghi cần BQL duyệt lại.'
            );
        } else {
            Flash::info(
                'Không có thay đổi nào.'
            );
        }

        $this->redirect(
            '/readings/' . $readingId
        );
    }

    public function submit(string $id): void
    {
        $readingId = $this->routeId($id);

        $input = $this->only([
            'version_token'
        ]);

        try {
            $this->service->submit(
                $readingId,
                (string) $input['version_token']
            );

            Flash::success(
                'Đã gửi chỉ số cho BQL duyệt.'
            );
        } catch (ValidationException $e) {
            Flash::error($e->getMessage());
        }

        $this->redirect(
            '/readings/' . $readingId
        );
    }
}
