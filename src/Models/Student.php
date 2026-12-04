<?php
namespace App\Models;

use App\Core\Filters;

final class Student
{
    /** Students with fee figures for the given filters */
    public static function list(Filters $f, int $limit = 5000): array   // rows include s.user_id (empty = no portal login)
    {
        [$w, $p] = $f->studentWhere(); [$h, $hp] = $f->feeHaving();
        return qa(FIN_SQL . " WHERE $w GROUP BY s.id HAVING $h ORDER BY s.id DESC LIMIT " . max(1, $limit), array_merge($p, $hp));
    }

    /** Male / Female / not-set counts for the same filters (ignoring the gender filter itself) */
    public static function genderCountsFor(Filters $f): array
    {
        $g = clone $f; $g->gender = '';
        [$w, $p] = $g->studentWhere(); [$h, $hp] = $g->feeHaving();
        $c = ['Male' => 0, 'Female' => 0, 'Other' => 0];
        foreach (qa("SELECT t.gender, COUNT(*) n FROM (" . FIN_SQL . " WHERE $w GROUP BY s.id HAVING $h) t GROUP BY t.gender", array_merge($p, $hp)) as $r)
            $c[in_array($r['gender'], ['Male', 'Female'], true) ? $r['gender'] : 'Other'] += (int)$r['n'];
        return $c;
    }

    public static function genderCounts(array $rows): array
    {
        $c = ['Male' => 0, 'Female' => 0, 'Other' => 0];
        foreach ($rows as $r) { $g = $r['gender'] ?? ''; $c[isset($c[$g]) && $g !== 'Other' ? $g : 'Other']++; }
        return $c;
    }

    public static function quickSearch(string $q): array
    {
        $l = '%' . addcslashes($q, '%_\\') . '%';
        return qa("SELECT s.student_no, s.name, c.name course FROM students s JOIN courses c ON c.id=s.course_id WHERE s.status='active' AND (s.name LIKE ? OR s.student_no LIKE ? OR s.phone LIKE ?) ORDER BY s.name LIMIT 12", [$l, $l, $l]);
    }
}
