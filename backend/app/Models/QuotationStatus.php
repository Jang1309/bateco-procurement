<?php

namespace App\Models;

use App\Support\LocalizedCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QuotationStatus extends Model
{
    protected $connection = 'procurement';

    protected $table = 'quotation_statuses';

    public const SLUG_DRAFT = 'draft';

    public const SLUG_PENDING_RESPONSE = 'pending_response';

    public const SLUG_PENDING_EVALUATION = 'pending_evaluation';

    public const SLUG_EVALUATING = 'evaluating';

    public const SLUG_RESPONDED = 'responded';

    public const SLUG_NO_QUOTE = 'no_quote';

    public const SLUG_RETURNED = 'returned';

    public const SLUG_COMPLETED = 'completed';

    public const SLUG_CANCELLED = 'cancelled';

    public const SLUG_PENDING_APPROVAL = 'pending_approval';

    public const SLUG_APPROVED = 'approved';

    public const SLUG_REJECTED = 'rejected';

    /** @var array<string, array{vi: string, en: string}> */
    private const SLUG_LABELS = [
        self::SLUG_DRAFT => ['vi' => 'Nháp', 'en' => 'Draft'],
        self::SLUG_PENDING_RESPONSE => ['vi' => 'Chờ phản hồi', 'en' => 'Pending response'],
        self::SLUG_PENDING_EVALUATION => ['vi' => 'Chờ đánh giá', 'en' => 'Pending evaluation'],
        self::SLUG_EVALUATING => ['vi' => 'Đang đánh giá', 'en' => 'Evaluating'],
        self::SLUG_RESPONDED => ['vi' => 'Đã báo giá', 'en' => 'Quoted'],
        self::SLUG_NO_QUOTE => ['vi' => 'Không báo giá', 'en' => 'No quote'],
        self::SLUG_RETURNED => ['vi' => 'Trả lại NCC', 'en' => 'Returned to supplier'],
        self::SLUG_COMPLETED => ['vi' => 'Hoàn thành', 'en' => 'Completed'],
        self::SLUG_CANCELLED => ['vi' => 'Đã hủy', 'en' => 'Cancelled'],
        self::SLUG_PENDING_APPROVAL => ['vi' => 'Chờ phê duyệt', 'en' => 'Pending approval'],
        self::SLUG_APPROVED => ['vi' => 'Đã phê duyệt', 'en' => 'Approved'],
        self::SLUG_REJECTED => ['vi' => 'Từ chối', 'en' => 'Rejected'],
    ];

    /** Thứ tự nhóm trên danh sách: việc đang chờ xử lý trước, đã kết thúc sau. */
    private const WORKFLOW_ORDER = [
        self::SLUG_DRAFT,
        self::SLUG_PENDING_RESPONSE,
        self::SLUG_RETURNED,
        self::SLUG_RESPONDED,
        self::SLUG_NO_QUOTE,
        self::SLUG_PENDING_EVALUATION,
        self::SLUG_EVALUATING,
        self::SLUG_PENDING_APPROVAL,
        self::SLUG_REJECTED,
        self::SLUG_APPROVED,
        self::SLUG_COMPLETED,
        self::SLUG_CANCELLED,
    ];

    /** @var array<string, int>|null */
    private static ?array $idBySlug = null;

    /** @var array<int, string>|null */
    private static ?array $slugById = null;

    protected $fillable = [
        'name_vi',
        'name_en',
    ];

    public static function flushCache(): void
    {
        self::$idBySlug = null;
        self::$slugById = null;
    }

    public static function idOf(string $slug): int
    {
        self::bootCache();
        $slug = strtolower(trim($slug));
        if (! isset(self::$idBySlug[$slug])) {
            throw new RuntimeException("Unknown quotation status slug: {$slug}");
        }

        return (int) self::$idBySlug[$slug];
    }

    /** @param  list<string>  $slugs @return list<int> */
    public static function idsOf(array $slugs): array
    {
        return array_values(array_map(static fn (string $s) => self::idOf($s), $slugs));
    }

    public static function slugOf(int $id): string
    {
        self::bootCache();
        if (! isset(self::$slugById[$id])) {
            throw new RuntimeException("Unknown quotation status id: {$id}");
        }

        return self::$slugById[$id];
    }

    /**
     * Bravo B30BizDoc.DocStatus (B00DocStatus.DocStatusKey) for quotation header sync.
     */
    public static function bravoDocStatusForId(int $statusId): ?int
    {
        return match (self::slugOf($statusId)) {
            self::SLUG_DRAFT => 0,
            self::SLUG_PENDING_RESPONSE => 1,
            self::SLUG_RETURNED => 1,
            self::SLUG_RESPONDED => 6,
            self::SLUG_PENDING_EVALUATION => 2,
            self::SLUG_COMPLETED => 4,
            self::SLUG_CANCELLED => 9,
            default => null,
        };
    }

    public static function slugForBravoDocStatus(?int $docStatusKey): ?string
    {
        if ($docStatusKey === null) {
            return null;
        }

        return match ((int) $docStatusKey) {
            0 => self::SLUG_DRAFT,
            1 => self::SLUG_PENDING_RESPONSE,
            2 => self::SLUG_PENDING_EVALUATION,
            4 => self::SLUG_COMPLETED,
            6 => self::SLUG_RESPONDED,
            9 => self::SLUG_CANCELLED,
            default => null,
        };
    }

    public static function bravoDocStatusForSlug(?string $slug): ?int
    {
        $slug = strtolower(trim((string) $slug));
        if ($slug === '' || $slug === 'all') {
            return null;
        }

        try {
            return self::bravoDocStatusForId(self::idOf($slug));
        } catch (RuntimeException) {
            return null;
        }
    }

    /** ORDER BY theo thứ tự quy trình cho cột status_id local. */
    public static function workflowOrderSql(string $statusIdColumn): string
    {
        $cases = '';
        foreach (self::WORKFLOW_ORDER as $rank => $slug) {
            $cases .= ' WHEN '.self::idOf($slug).' THEN '.$rank;
        }

        return "CASE {$statusIdColumn}{$cases} ELSE 99 END";
    }

    /** ORDER BY cho Bravo DocStatus: đang xử lý theo số bước, rồi Đã hoàn thiện (4), Đã khóa (5), Đã hủy (9). */
    public static function bravoDocStatusOrderSql(string $docStatusColumn): string
    {
        return "CASE {$docStatusColumn} WHEN 4 THEN 97 WHEN 5 THEN 98 WHEN 9 THEN 99 ELSE {$docStatusColumn} END";
    }

    public static function resolveLocalizedLabel(?string $nameVi, ?string $nameEn, ?string $locale = null): string
    {
        return LocalizedCatalog::resolveName($nameVi, $nameEn, $locale);
    }

    public static function localizedLabelSqlExpr(string $alias, ?string $locale = null): string
    {
        $locale = $locale ?? LocalizedCatalog::resolveUserLocale();
        $column = $locale === 'en' ? 'name_en' : 'name_vi';

        return "{$alias}.{$column}";
    }

    public static function labelColumnFor(string $slugColumn): string
    {
        return $slugColumn === 'status' ? 'status_label' : $slugColumn.'_label';
    }

    /**
     * @return array{0: string, 1: string} SQL select fragments: slug column, localized label column
     */
    public static function selectSqlFragments(string $alias, string $slugColumn = 'status'): array
    {
        $labelColumn = self::labelColumnFor($slugColumn);

        return [
            self::slugSqlExpr($alias)." AS {$slugColumn}",
            self::localizedLabelSqlExpr($alias)." AS {$labelColumn}",
        ];
    }

    public static function slugSqlExpr(string $alias = 'qs'): string
    {
        $parts = [];
        foreach (self::SLUG_LABELS as $slug => $labels) {
            $nameSql = str_replace("'", "''", $labels['vi']);
            $sl = str_replace("'", "''", $slug);
            $parts[] = "WHEN {$alias}.name_vi = N'{$nameSql}' THEN N'{$sl}'";
        }

        return '(CASE '.implode(' ', $parts).' END)';
    }

    private static function bootCache(): void
    {
        if (self::$idBySlug !== null) {
            return;
        }

        self::$idBySlug = [];
        self::$slugById = [];

        $byNameVi = [];
        foreach (DB::connection('procurement')->table('quotation_statuses')->orderBy('id')->get(['id', 'name_vi']) as $row) {
            $byNameVi[trim((string) $row->name_vi)] = (int) $row->id;
        }

        foreach (self::SLUG_LABELS as $slug => $labels) {
            $nameVi = $labels['vi'];
            if (! isset($byNameVi[$nameVi])) {
                throw new RuntimeException("quotation_statuses missing name_vi: {$nameVi}");
            }
            $id = (int) $byNameVi[$nameVi];
            self::$idBySlug[$slug] = $id;
            self::$slugById[$id] = $slug;
        }
    }
}
