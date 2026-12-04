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
        if ($this->isPost() && post('do') === 'logins') { $this->bulkLogins(); return; }
        $f = Filters::fromArray($_GET, 'active');
        $rows = Student::list($f);
        $noLogin = count(array_filter($rows, fn($r) => !$r['user_id']));
        if ($this->get('login') === 'none') $rows = array_values(array_filter($rows, fn($r) => !$r['user_id']));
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
        $this->page('Students', 'students/index', ['f' => $f, 'rows' => $rows, 'opts' => $opts, 'counts' => Student::genderCountsFor($f), 'noLogin' => $noLogin, 'loginFilter' => $this->get('login') === 'none']);
    }

    /** Create (or reset) portal logins for the ticked students and download their login details as Excel */
    private function bulkLogins(): void
    {
        need('students.manage');
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))), 0, 2000);
        if (!$ids) { flash('warning', 'Tick the students first.'); redirect('app/students.php'); }
        $mode = post('pw_mode') === 'custom' ? 'custom' : 'auto';
        try { if ($mode === 'custom') \App\Services\Accounts::choosePassword('custom', (string)($_POST['pw_custom'] ?? '')); }
        catch (\RuntimeException $e) { flash('danger', e($e->getMessage())); redirect('app/students.php'); }
        $onlyMissing = post('only_missing') === '1';
        $out = []; @set_time_limit(300);
        foreach (qa("SELECT s.*, c.name course_name FROM students s JOIN courses c ON c.id=s.course_id WHERE s.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY s.name", $ids) as $s) {
            if ($onlyMissing && $s['user_id']) continue;
            $pw = \App\Services\Accounts::choosePassword($mode, (string)($_POST['pw_custom'] ?? ''));
            $uid = \App\Services\Accounts::setStudentLogin($s, $pw);
            $out[] = [$s['student_no'], $s['name'], $s['father_name'], $s['course_name'], (string)qv("SELECT username FROM users WHERE id=?", [$uid]), $pw, $s['email'], $s['phone']];
        }
        audit('bulk_logins', count($out) . ' students, ' . $mode . ' password');
        if (!$out) { flash('info', 'All ticked students already have a login.'); redirect('app/students.php'); }
        \App\Services\Export::send('xlsx', 'Student logins', 'student-logins-' . date('Ymd-His'), ['Student ID', 'Name', 'Father', 'Course', 'Username', 'Password', 'Email (can also log in)', 'Phone'], $out, [],
            'Login page: ' . site_url() . 'login.php — keep this file private, give each student only their own row');
    }

    /** JSON for the "find student" box on Collect Fee */
    public function search(): void
    {
        need('fees.collect', 'students.view', 'fees.pending');
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 40);
        $this->json(mb_strlen($q) < 2 ? [] : Student::quickSearch($q));
    }
}
