<?php
namespace App\Core;

/**
 * Validated list / report filters shared by Students, Reports, Pending, Applications and ID cards.
 * Everything coming from the URL is whitelisted or cast here, so models only ever receive clean values.
 */
final class Filters
{
    public const GENDERS = ['Male' => 'Male', 'Female' => 'Female', 'Other' => 'Other', 'none' => 'Not set'];
    public const STATUSES = ['active' => 'Active', 'inactive' => 'Inactive', 'completed' => 'Completed', 'dropped' => 'Dropped', 'all' => 'All'];
    public const METHODS = ['Cash', 'Online Transfer', 'Bank Deposit', 'Cheque', 'JazzCash/Easypaisa'];
    /** fee position of a student (uses the FIN_SQL columns) */
    public const FEE = ['overdue' => 'Overdue (must pay now)', 'remaining' => 'Has balance to pay', 'week' => 'Due within 7 days', 'never' => 'Nothing paid yet', 'paid' => 'Fully paid'];

    public string $from = ''; public string $to = '';
    public int $course = 0; public int $batch = 0; public int $shift = 0; public int $year = 0;
    public string $group = 'institute';
    public string $gender = ''; public string $fee = ''; public string $status = 'active'; public string $inst = ''; public string $method = ''; public string $q = '';

    public static function fromArray(array $in, string $defaultStatus = 'active'): self
    {
        $f = new self();
        $date = static fn($v, $d) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int)substr($v, 5, 2), (int)substr($v, 8, 2), (int)substr($v, 0, 4)) ? $v : $d;
        $f->from = $date($in['from'] ?? null, date('Y-m-01'));
        $f->to = $date($in['to'] ?? null, date('Y-m-d'));
        if ($f->from > $f->to) [$f->from, $f->to] = [$f->to, $f->from];
        foreach (['course', 'batch', 'shift', 'year'] as $k) $f->$k = is_scalar($in[$k] ?? 0) ? max(0, (int)($in[$k] ?? 0)) : 0;
        $g = is_scalar($in['gender'] ?? '') ? (string)($in['gender'] ?? '') : '';
        $f->gender = isset(self::GENDERS[$g]) ? $g : '';
        $f->group = ($in['group'] ?? '') === 'course' ? 'course' : 'institute';
        $fe = is_scalar($in['fee'] ?? '') ? (string)($in['fee'] ?? '') : '';
        $f->fee = isset(self::FEE[$fe]) ? $fe : '';
        $s = is_scalar($in['status'] ?? null) ? (string)$in['status'] : $defaultStatus;
        $f->status = isset(self::STATUSES[$s]) ? $s : $defaultStatus;
        $i = is_scalar($in['inst'] ?? '') ? (string)($in['inst'] ?? '') : '';
        $f->inst = $i === 'main' ? 'main' : ((int)$i > 0 ? (string)(int)$i : '');
        $m = is_scalar($in['method'] ?? '') ? (string)($in['method'] ?? '') : '';
        $f->method = in_array($m, self::METHODS, true) ? $m : '';
        $f->q = is_scalar($in['q'] ?? '') ? mb_substr(trim(strip_tags((string)($in['q'] ?? ''))), 0, 60) : '';
        return $f;
    }

    /**
     * SQL conditions on students (alias s) joined with courses (alias c). Returns [sql, params].
     * Only placeholders are used — user input is never concatenated into SQL.
     */
    public function studentWhere(bool $withStatus = true, bool $withInst = true): array
    {
        $w = []; $p = [];
        if ($withStatus && $this->status !== 'all') { $w[] = 's.status=?'; $p[] = $this->status; }
        if ($this->course) { $w[] = 's.course_id=?'; $p[] = $this->course; }
        if ($this->batch) { $w[] = 's.batch_id=?'; $p[] = $this->batch; }
        if ($this->shift) { $w[] = 's.shift_id=?'; $p[] = $this->shift; }
        if ($this->year) { $w[] = 'YEAR(s.admission_date)=?'; $p[] = $this->year; }
        if ($this->gender === 'none') $w[] = "(s.gender IS NULL OR s.gender='')";
        elseif ($this->gender !== '') { $w[] = 's.gender=?'; $p[] = $this->gender; }
        if ($withInst && $this->inst === 'main') $w[] = 'c.institute_id IS NULL';
        elseif ($withInst && (int)$this->inst) { $w[] = 'c.institute_id=?'; $p[] = (int)$this->inst; }
        if ($this->q !== '') {
            $like = '%' . addcslashes($this->q, '%_\\') . '%';
            $w[] = '(s.name LIKE ? OR s.student_no LIKE ? OR s.phone LIKE ? OR s.father_name LIKE ? OR s.cnic LIKE ?)';
            array_push($p, $like, $like, $like, $like, $like);
        }
        return [$w ? implode(' AND ', $w) : '1=1', $p];
    }

    /** HAVING condition for the fee-status filter (query must use FIN_SQL ... GROUP BY s.id). Returns [sql, params]. */
    public function feeHaving(): array
    {
        return match ($this->fee) {
            'overdue' => ['overdue>0', []], 'remaining' => ['remaining>0', []], 'never' => ['paid<=0 AND fee>0', []], 'paid' => ['fee>0 AND remaining<=0', []],
            'week' => ['remaining>0 AND next_due<=?', [date('Y-m-d', strtotime('+7 days'))]], default => ['1=1', []],
        };
    }

    /** Query string that keeps the current filters (for export links) */
    public function query(array $extra = []): string
    {
        $a = ['from' => $this->from, 'to' => $this->to, 'course' => $this->course ?: null, 'batch' => $this->batch ?: null, 'shift' => $this->shift ?: null,
              'gender' => $this->gender ?: null, 'fee' => $this->fee ?: null, 'group' => $this->group === 'course' ? 'course' : null, 'status' => $this->status, 'inst' => $this->inst ?: null, 'method' => $this->method ?: null,
              'q' => $this->q !== '' ? $this->q : null, 'year' => $this->year ?: null];
        return http_build_query(array_filter($extra + $a, static fn($v) => $v !== null && $v !== ''));
    }

    /** Human text printed on exports, e.g. "Gender: Female · Course: DIT · Status: Active" */
    public function describe(array $names = [], bool $withStatus = true): string
    {
        $o = [];
        if ($this->gender !== '') $o[] = 'Gender: ' . self::GENDERS[$this->gender];
        if ($this->fee !== '') $o[] = 'Fee: ' . self::FEE[$this->fee];
        foreach (['course' => 'Course', 'batch' => 'Batch', 'shift' => 'Shift'] as $k => $l) if ($this->$k) $o[] = "$l: " . ($names[$k][$this->$k] ?? "#{$this->$k}");
        if ($withStatus && $this->status !== 'all') $o[] = 'Status: ' . ucfirst($this->status);
        if ($this->method !== '') $o[] = 'Method: ' . $this->method;
        if ($this->year) $o[] = 'Admission year: ' . $this->year;
        if ($this->q !== '') $o[] = 'Search: ' . $this->q;
        return implode(' · ', $o);
    }
}
