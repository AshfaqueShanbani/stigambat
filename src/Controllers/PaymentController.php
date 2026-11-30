<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Filters;
use App\Models\Report;
use App\Services\Export;

/** All Receipts: every payment with filters (date, gender, course, batch, method, collector, OK / void) + Excel / CSV / PDF. */
final class PaymentController extends Controller
{
    public function index(): void
    {
        need('reports.view');
        $f = Filters::fromArray($_GET, 'all');
        $state = in_array($this->get('state'), ['ok', 'void'], true) ? $this->get('state') : '';
        $by = (int)$this->get('by');
        [$w, $p] = $f->studentWhere(false);
        $sql = "SELECT p.*, s.name, s.student_no, s.father_name, s.gender, s.phone, c.name course, b.name batch, u.full_name collector
                FROM payments p JOIN students s ON s.id=p.student_id JOIN courses c ON c.id=s.course_id LEFT JOIN batches b ON b.id=s.batch_id LEFT JOIN users u ON u.id=p.collected_by
                WHERE p.paid_on BETWEEN ? AND ? AND $w" . ($f->method ? ' AND p.method=?' : '') . ($by ? ' AND p.collected_by=?' : '')
             . ($state === 'ok' ? ' AND p.voided=0' : ($state === 'void' ? ' AND p.voided=1' : '')) . " ORDER BY p.id DESC LIMIT 20000";
        $rows = qa($sql, array_merge([$f->from, $f->to], $p, $f->method ? [$f->method] : [], $by ? [$by] : []));
        $ok = array_filter($rows, fn($r) => !$r['voided']);
        $sum = ['total' => array_sum(array_column($ok, 'amount')), 'n' => count($ok), 'void' => count($rows) - count($ok),
                'cash' => array_sum(array_map(fn($r) => $r['method'] === 'Cash' ? (float)$r['amount'] : 0, $ok)),
                'male' => array_sum(array_map(fn($r) => $r['gender'] === 'Male' ? (float)$r['amount'] : 0, $ok)),
                'female' => array_sum(array_map(fn($r) => $r['gender'] === 'Female' ? (float)$r['amount'] : 0, $ok))];
        $collectors = array_column(qa("SELECT DISTINCT u.id, u.full_name FROM payments p JOIN users u ON u.id=p.collected_by ORDER BY u.full_name"), 'full_name', 'id');

        if (($fmt = $this->get('export')) !== '') {
            if (!can('reports.export')) { http_response_code(403); exit('Not allowed.'); }
            $heads = ['Receipt', 'Date', 'Student ID', 'Student', 'Father', 'Gender', 'Phone', 'Course', 'Batch', 'Method', 'Reference', 'Collected by', 'Status', 'Amount'];
            $out = array_map(fn($r) => [$r['receipt_no'], $r['paid_on'], $r['student_no'], $r['name'], $r['father_name'], $r['gender'], $r['phone'], $r['course'], $r['batch'], $r['method'], $r['reference'], $r['collector'],
                $r['voided'] ? 'VOID' : 'OK', $r['voided'] ? 0.0 : (float)$r['amount']], $rows);
            $tot = array_fill(0, count($heads), ''); $tot[0] = 'TOTAL (' . $sum['n'] . ' receipts)'; $tot[13] = (float)$sum['total'];
            Export::send(in_array($fmt, Export::FORMATS, true) ? $fmt : 'xlsx', 'All receipts', 'receipts-' . date('Ymd'), $heads, $out, $tot,
                "Period: {$f->from} to {$f->to} · " . $f->describe(Report::options(), false) . ($by ? ' · Collected by: ' . ($collectors[$by] ?? '') : ''));
        }
        $this->page('All Receipts', 'payments/index', ['f' => $f, 'rows' => $rows, 'sum' => $sum, 'state' => $state, 'by' => $by, 'collectors' => $collectors, 'opts' => Report::options()]);
    }
}
