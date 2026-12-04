<?php
require_once __DIR__ . '/../inc/bootstrap.php';
need('courses.manage'); $instOn = inst_ready();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = post('do');
    try {
        if ($do === 'master_on') { set_setting('admissions_open', '1'); }
        elseif ($do === 'cat_add' && post('name') !== '') { ex("INSERT IGNORE INTO categories (name) VALUES (?)", [post('name')]); }
        elseif ($do === 'cat_del') { ex("DELETE FROM categories WHERE id=?", [(int)post('id')]); }
        elseif ($do === 'shift_add' && post('name') !== '') { ex("INSERT IGNORE INTO shifts (name) VALUES (?)", [post('name')]); }
        elseif ($do === 'shift_del') { ex("DELETE FROM shifts WHERE id=?", [(int)post('id')]); }
        elseif ($do === 'admission') { ex("UPDATE courses SET admission_open=1-admission_open WHERE id=?", [(int)post('id')]); }
        elseif ($do === 'course_del') {
            if (qv("SELECT 1 FROM students WHERE course_id=?", [(int)post('id')])) throw new RuntimeException('This course has students. Set it to Inactive instead of deleting.');
            ex("DELETE FROM courses WHERE id=?", [(int)post('id')]);
        } elseif ($do === 'course_save') {
            $id = (int)post('id'); if (post('name') === '') throw new RuntimeException('Course name required.');
            $img = save_image('image', 'courses', 900);
            $v = [(int)post('category_id') ?: null, post('name'), nul(post('description')), nul(post('duration')), (float)post('total_fee'), max(1, (int)post('installments')), !empty($_POST['admission_open']) ? 1 : 0, nul(post('admission_start')), nul(post('admission_end')), post('status') === 'inactive' ? 'inactive' : 'active'];
            if ($id) { ex("UPDATE courses SET category_id=?,name=?,description=?,duration=?,total_fee=?,installments=?,admission_open=?,admission_start=?,admission_end=?,status=?" . ($img ? ",image=?" : "") . " WHERE id=?", array_merge($v, $img ? [$img] : [], [$id])); }
            else { $id = (int)ex("INSERT INTO courses (category_id,name,description,duration,total_fee,installments,admission_open,admission_start,admission_end,status,image) VALUES (?,?,?,?,?,?,?,?,?,?,?)", array_merge($v, [$img])); }
            if ($instOn) ex("UPDATE courses SET institute_id=? WHERE id=?", [(int)post('institute_id') ?: null, $id]);
            if (fee_kind_ready()) ex("UPDATE courses SET admission_fee=? WHERE id=?", [min(max(0, (float)post('admission_fee')), (float)post('total_fee')), $id]);
            ex("DELETE FROM course_shift WHERE course_id=?", [$id]);
            foreach ((array)($_POST['shifts'] ?? []) as $sid) ex("INSERT IGNORE INTO course_shift (course_id,shift_id) VALUES (?,?)", [$id, (int)$sid]);
        }
        audit('courses_' . $do); flash('success', 'Saved.');
    } catch (RuntimeException $e) { flash('danger', e($e->getMessage())); } catch (mysqli_sql_exception $e) { flash('danger', 'Could not save (duplicate or in use).'); }
    redirect('app/courses.php');
}
$cats = qa("SELECT c.*, (SELECT COUNT(*) FROM courses WHERE category_id=c.id) n FROM categories c ORDER BY sort_order, name");
$shifts = qa("SELECT * FROM shifts ORDER BY id");
$courses = qa("SELECT c.*, cat.name cat, (SELECT GROUP_CONCAT(s.name SEPARATOR ', ') FROM course_shift cs JOIN shifts s ON s.id=cs.shift_id WHERE cs.course_id=c.id) shift_names,
               (SELECT COUNT(*) FROM students WHERE course_id=c.id AND status='active') n FROM courses c LEFT JOIN categories cat ON cat.id=c.category_id ORDER BY cat.name, c.name");
$e = isset($_GET['edit']) ? (q1("SELECT * FROM courses WHERE id=?", [(int)$_GET['edit']]) ?: []) : null;
$eShifts = $e ? array_column(qa("SELECT shift_id FROM course_shift WHERE course_id=?", [(int)($e['id'] ?? 0)]), 'shift_id') : [];
page_start('Courses & Shifts');
echo App\Core\View::render('courses/index', compact('courses', 'cats', 'shifts', 'e', 'eShifts', 'instOn'));
page_end();
