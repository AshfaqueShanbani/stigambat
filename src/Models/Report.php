<?php
namespace App\Models;

use App\Core\Filters;

/**
 * All reports. Each report returns ['heads' => [...], 'rows' => [...], 'totals' => [...], 'dated' => bool].
 * Floats = money, ints = counts. Every student-based report respects the gender / course / batch / shift / institute / status filters.
 */
final class Report
{
    public const TYPES = [
        'collection' => 'Fee collection (receipts)',
        'daily'      => 'Day-wise collection',
        'pending'    => 'Pending / outstanding fees',
        'defaulters' => 'Overdue defaulters',
        'students'   => 'Student register (all details)',
        'gender'     => 'Male / Female summary (course-wise)',
        'course'     => 'Course-wise fee summary',
        'expenses'   => 'Expenses',
        'trainers'   => 'Trainer earnings (share of fees)',
    ];
    /** reports that use the From / To dates */
    public const DATED = ['collection', 'daily', 'expenses', 'trainers'];

    /** reports where the student Status filter applies */
    public static function usesStatus(string $type): bool { return in_array($type, ['pending', 'defaulters', 'students', 'gender', 'course'], true); }

    public static function permitted(string $type): bool
    {
        return match ($type) { 'trainers' => can('trainers.earnings'), 'expenses' => can('expenses.manage', 'reports.view'), default => can('reports.view') };
    }

    public static function build(string $type, Filters $f): array
    {
        $r = match ($type) {
            'collection' => self::collection($f), 'daily' => self::daily($f), 'pending' => self::pending($f, false), 'defaulters' => self::pending($f, true),
            'students' => self::students($f), 'gender' => self::gender($f), 'course' => self::course($f), 'expenses' => self::expenses($f), 'trainers' => self::trainers($f),
            default => throw new \InvalidArgumentException('Unknown report'),
        };
        return $r + ['dated' => in_array($type, self::DATED, true)];
    }

    /** column-sum helper for the TOTAL row */
    public static function sum(array $rows, int $i): float|int
    {
        $s = 0; foreach ($rows as $r) $s += is_numeric($r[$i] ?? null) ? $r[$i] : 0; return $s;
    }

    private static function totals(array $rows, int $width, array $sumCols): array
    {
        $t = array_fill(0, $width, ''); $t[0] = 'TOTAL (' . count($rows) . ')';
        foreach ($sumCols as $i) $t[$i] = self::sum($rows, $i);
        return $t;
    }

    private static function collection(Filters $f): array
    {
        [$w, $p] = $f->studentWhere(false);
        $sql = "SELECT p.receipt_no, p.paid_on, p.method, p.amount, p.tax_amount, s.student_no, s.name, s.father_name, s.gender, s.phone, c.name course, b.name batch, u.full_name col
                FROM payments p JOIN students s ON s.id=p.student_id JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id LEFT JOIN users u ON u.id=p.collected_by
                WHERE p.voided=0 AND p.paid_on BETWEEN ? AND ? AND $w" . ($f->method ? " AND p.method=?" : '') . " ORDER BY p.paid_on, p.id";
        $params = array_merge([$f->from, $f->to], $p, $f->method ? [$f->method] : []);
        $rows = [];
        foreach (qa($sql, $params) as $x) $rows[] = [$x['receipt_no'], $x['paid_on'], $x['student_no'], $x['name'], $x['father_name'], $x['gender'], $x['phone'], $x['course'], $x['batch'], $x['method'], $x['col'], (float)$x['amount'], (float)$x['tax_amount']];
        $heads = ['Receipt', 'Date', 'Student ID', 'Student', 'Father', 'Gender', 'Phone', 'Course', 'Batch', 'Method', 'Collected by', 'Amount', 'Tax'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [11, 12])];
    }

    private static function daily(Filters $f): array
    {
        [$w, $p] = $f->studentWhere(false);
        $rows = [];
        foreach (qa("SELECT p.paid_on d, COUNT(*) n, SUM(IF(s.gender='Male',p.amount,0)) male, SUM(IF(s.gender='Female',p.amount,0)) female,
                     SUM(IF(p.method='Cash',p.amount,0)) cash, SUM(IF(p.method<>'Cash',p.amount,0)) oth, SUM(p.amount) t
                     FROM payments p JOIN students s ON s.id=p.student_id JOIN courses c ON c.id=s.course_id
                     WHERE p.voided=0 AND p.paid_on BETWEEN ? AND ? AND $w GROUP BY p.paid_on ORDER BY p.paid_on", array_merge([$f->from, $f->to], $p)) as $x)
            $rows[] = [$x['d'], (int)$x['n'], (float)$x['male'], (float)$x['female'], (float)$x['cash'], (float)$x['oth'], (float)$x['t']];
        $heads = ['Date', 'Receipts', 'From male students', 'From female students', 'Cash', 'Other methods', 'Total'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [1, 2, 3, 4, 5, 6])];
    }

    private static function pending(Filters $f, bool $overdueOnly): array
    {
        [$w, $p] = $f->studentWhere(); [$h, $hp] = $f->feeHaving();
        $rows = [];
        foreach (qa(FIN_SQL . " WHERE $w GROUP BY s.id HAVING " . ($overdueOnly ? 'overdue>0' : 'remaining>0') . " AND $h ORDER BY overdue DESC, s.name", array_merge($p, $hp)) as $x)
            $rows[] = [$x['student_no'], $x['name'], $x['father_name'], $x['gender'], $x['course_name'], $x['batch_name'], $x['shift_name'], $x['phone'], (float)$x['fee'], (float)$x['paid'], (float)$x['remaining'], (float)$x['overdue'], $x['next_due']];
        $heads = ['Student ID', 'Student', 'Father', 'Gender', 'Course', 'Batch', 'Shift', 'Phone', 'Net fee', 'Paid', 'Remaining', 'Overdue', 'Next due'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [8, 9, 10, 11])];
    }

    private static function students(Filters $f): array
    {
        [$w, $p] = $f->studentWhere(); [$h, $hp] = $f->feeHaving();
        $rows = [];
        foreach (qa(FIN_SQL . " WHERE $w GROUP BY s.id HAVING $h ORDER BY s.id", array_merge($p, $hp)) as $x)
            $rows[] = [$x['student_no'], $x['name'], $x['father_name'], $x['gender'], $x['cnic'], $x['dob'], $x['phone'], $x['email'], $x['address'], $x['course_name'], $x['batch_name'], $x['shift_name'],
                       $x['admission_date'], $x['status'], (float)$x['fee'], (float)$x['paid'], (float)$x['remaining']];
        $heads = ['Student ID', 'Name', 'Father', 'Gender', 'CNIC', 'Date of birth', 'Phone', 'Email', 'Address', 'Course', 'Batch', 'Shift', 'Admission', 'Status', 'Net fee', 'Paid', 'Remaining'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [14, 15, 16])];
    }

    private static function gender(Filters $f): array
    {
        $g = clone $f; $g->gender = '';                                   // this report splits by gender itself
        [$w, $p] = $g->studentWhere();
        $rows = [];
        foreach (qa("SELECT c.name, SUM(s.gender='Male') m, SUM(s.gender='Female') fe, SUM(s.gender NOT IN ('Male','Female') OR s.gender IS NULL) o, COUNT(*) n,
                     SUM(IF(s.gender='Male',x.paid,0)) mp, SUM(IF(s.gender='Female',x.paid,0)) fp, SUM(x.rem) rem
                     FROM students s JOIN courses c ON c.id=s.course_id
                     LEFT JOIN (SELECT student_id, SUM(paid) paid, SUM(amount-paid) rem FROM fee_installments GROUP BY student_id) x ON x.student_id=s.id
                     WHERE $w GROUP BY c.id ORDER BY c.name", $p) as $x)
            $rows[] = [$x['name'], (int)$x['m'], (int)$x['fe'], (int)$x['o'], (int)$x['n'], (float)$x['mp'], (float)$x['fp'], (float)$x['rem']];
        $heads = ['Course', 'Male', 'Female', 'Other / not set', 'Total students', 'Paid by male', 'Paid by female', 'Pending'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [1, 2, 3, 4, 5, 6, 7])];
    }

    private static function course(Filters $f): array
    {
        [$w, $p] = $f->studentWhere();
        $rows = [];
        foreach (qa("SELECT c.name, COUNT(DISTINCT s.id) n, COALESCE(SUM(i.amount),0) fee, COALESCE(SUM(i.paid),0) paid
                     FROM students s JOIN courses c ON c.id=s.course_id LEFT JOIN fee_installments i ON i.student_id=s.id
                     WHERE $w GROUP BY c.id ORDER BY c.name", $p) as $x)
            $rows[] = [$x['name'], (int)$x['n'], (float)$x['fee'], (float)$x['paid'], (float)$x['fee'] - (float)$x['paid']];
        $heads = ['Course', 'Students', 'Total fee', 'Collected', 'Pending'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [1, 2, 3, 4])];
    }

    private static function expenses(Filters $f): array
    {
        if (!exp_ready()) return ['heads' => ['Date'], 'rows' => [], 'totals' => []];
        $w = "e.spent_on BETWEEN ? AND ?"; $p = [$f->from, $f->to];
        if ($f->inst === 'main') $w .= " AND e.institute_id IS NULL"; elseif ((int)$f->inst) { $w .= " AND e.institute_id=?"; $p[] = (int)$f->inst; }
        if ($f->q !== '') { $l = '%' . addcslashes($f->q, '%_\\') . '%'; $w .= " AND (e.title LIKE ? OR e.title_sd LIKE ? OR e.paid_by LIKE ?)"; array_push($p, $l, $l, $l); }
        $rows = [];
        foreach (qa("SELECT e.* FROM expenses e WHERE $w ORDER BY e.spent_on, e.id", $p) as $x)
            $rows[] = [$x['spent_on'], $x['category'], $x['title'], $x['title_sd'], $x['paid_by'], $x['method'], (float)$x['amount'], $x['remarks']];
        $heads = ['Date', 'Category', 'Details', 'Details (Sindhi)', 'Paid by', 'Method', 'Amount', 'Remarks'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [6])];
    }

    private static function trainers(Filters $f): array
    {
        $rows = [];
        foreach (trainer_earnings($f->from, $f->to) as $x)
            $rows[] = [$x['full_name'], $x['batch_name'], $x['subject'], $x['pay_type'] === 'fixed' ? 'Fixed ' . money($x['pay_value']) . '/mo' : $x['pay_type'], (float)$x['collected'], $x['pct'] !== null ? (float)$x['pct'] : '', (float)$x['share']];
        $heads = ['Trainer', 'Batch', 'Subject', 'Pay type', 'Fees collected (batch)', 'Share %', 'Trainer share'];
        return ['heads' => $heads, 'rows' => $rows, 'totals' => self::totals($rows, count($heads), [4, 6])];
    }

    /** Dropdown option lists for the filter bar */
    public static function options(): array
    {
        $o = ['course' => array_column(qa("SELECT id,name FROM courses ORDER BY name"), 'name', 'id'),
              'batch' => array_column(qa("SELECT b.id, CONCAT(b.name,' — ',c.name) name FROM batches b JOIN courses c ON c.id=b.course_id ORDER BY b.id DESC"), 'name', 'id'),
              'shift' => array_column(qa("SELECT id,name FROM shifts ORDER BY id"), 'name', 'id'),
              'year' => array_column(qa("SELECT DISTINCT YEAR(admission_date) y FROM students WHERE admission_date IS NOT NULL ORDER BY y DESC"), 'y', 'y'),
              'inst' => []];
        if ($i = institutes()) $o['inst'] = ['main' => 'Main institute'] + array_column($i, 'name', 'id');
        return $o;
    }
}
