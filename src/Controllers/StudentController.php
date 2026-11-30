<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\Filters;
use App\Models\Report;
use App\Models\Student;
use App\Services\Export;

/** Students list with filters (course, batch, shift, gender, status, year, search) + Excel download. */
final class StudentController extends Controller
{
    public function index(): void
    {
        need('students.view');
        if ($this->isPost() && post('do') === 'gender') {           // bulk "set gender" for ticked students
            need('students.manage');
            $g = in_array(post('gender'), ['Male', 'Female'], true) ? post('gender') : '';
            $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))), 0, 2000);
            if ($g && $ids) {
                $n = (int)ex("UPDATE students SET gender=? WHERE id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")", array_merge([$g], $ids));
                audit('students_gender', "$n students -> $g"); flash('success', "Gender set to <b>$g</b> for $n students.");
            } else flash('warning', 'Tick students and choose Male or Female.');
            redirect('app/students.php' . (($qs = (string)($_SERVER['QUERY_STRING'] ?? '')) !== '' ? '?' . $qs : ''));
        }
        $f = Filters::fromArray($_GET, 'active');
        $rows = Student::list($f);
        $opts = Report::options();
        $fmt = $this->get('export');
        if ($fmt !== '') {
            if (!can('reports.export')) { http_response_code(403); exit('Not allowed.'); }
            $heads = ['Student ID', 'Name', 'Father', 'Gender', 'CNIC', 'Phone', 'Email', 'Course', 'Batch', 'Shift', 'Admission', 'Status', 'Net fee', 'Paid', 'Remaining', 'Overdue (pay now)', 'Next due'];
            $out = array_map(fn($s) => [$s['student_no'], $s['name'], $s['father_name'], $s['gender'], $s['cnic'], $s['phone'], $s['email'], $s['course_name'], $s['batch_name'], $s['shift_name'],
                $s['admission_date'], $s['status'], (float)$s['fee'], (float)$s['paid'], (float)$s['remaining'], (float)$s['overdue'], $s['next_due']], $rows);
            $tot = array_fill(0, count($heads), ''); $tot[0] = 'TOTAL (' . count($out) . ')';
            foreach ([12, 13, 14, 15] as $i) $tot[$i] = Report::sum($out, $i);
            Export::send(in_array($fmt, Export::FORMATS, true) ? $fmt : 'xlsx', 'Students', 'students-' . date('Ymd'), $heads, $out, $tot, 'As on ' . date('d M Y') . ' · ' . $f->describe($opts));
        }
        $this->page('Students', 'students/index', ['f' => $f, 'rows' => $rows, 'opts' => $opts, 'counts' => Student::genderCountsFor($f)]);
    }

    /** JSON for the "find student" box on Collect Fee */
    public function search(): void
    {
        need('fees.collect', 'students.view', 'fees.pending');
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 40);
        $this->json(mb_strlen($q) < 2 ? [] : Student::quickSearch($q));
    }
}
