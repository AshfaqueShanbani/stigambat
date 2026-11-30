<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Filters;
use App\Models\Report;
use App\Services\Export;

/** Reports: one screen, every filter (incl. Male / Female), download as Excel / CSV / PDF. */
final class ReportController extends Controller
{
    public function index(): void
    {
        need('reports.view', 'trainers.earnings', 'expenses.manage');
        $allowed = array_filter(Report::TYPES, [Report::class, 'permitted'], ARRAY_FILTER_USE_KEY);
        $type = $this->get('r', (string)array_key_first($allowed));
        if (!isset($allowed[$type])) $type = (string)array_key_first($allowed);
        $f = Filters::fromArray($_GET, 'active');
        $data = Report::build($type, $f);
        $opts = Report::options();

        $fmt = $this->get('export');
        if ($fmt !== '') {
            if (!can('reports.export')) { http_response_code(403); exit('You do not have the right to download reports.'); }
            if (!in_array($fmt, Export::FORMATS, true)) $fmt = 'xlsx';
            $sub = trim(($data['dated'] ? "Period: {$f->from} to {$f->to}" : 'As on ' . date('d M Y')) . ' · ' . $f->describe($opts, Report::usesStatus($type)), ' ·');
            Export::send($fmt, $allowed[$type], $type . '-' . date('Ymd'), $data['heads'], $data['rows'], $data['totals'], $sub);
        }
        $this->page('Reports', 'reports/index', ['types' => $allowed, 'type' => $type, 'f' => $f, 'data' => $data, 'opts' => $opts]);
    }
}
