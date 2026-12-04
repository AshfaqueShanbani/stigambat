<?php
namespace App\Controllers;

use App\Core\Controller;

/**
 * My Profile — every logged-in user.
 *  Staff: name, email, phone, photo, password.
 *  Students: email, phone, photo, password always. Name, father, CNIC, DOB, gender, address, education only when the
 *  Administrator switches on "Students can edit their full profile" (Settings). Fees, course, batch, shift, status,
 *  admission date and student ID are NEVER editable here — only whitelisted fields are read from the form.
 */
final class ProfileController extends Controller
{
    /** fields a student may change only when full editing is switched on */
    public const FULL_FIELDS = ['name', 'father_name', 'cnic', 'dob', 'gender', 'address'];

    public static function fullEditOn(): bool { return S('student_full_edit', '0') === '1'; }

    public function index(): void
    {
        $u = need_login();
        $stu = can('student.portal') ? my_student() : null;
        if ($stu) ensure_student_columns();
        if ($this->isPost()) {
            try {
                if (post('do') === 'pw') $this->password($u);
                elseif ($stu) $this->saveStudent($u, my_student());
                else $this->saveStaff($u);
            } catch (\RuntimeException $e) { flash('danger', e($e->getMessage())); }
            redirect('app/profile.php');
        }
        $this->page('My Profile', 'profile/index', ['u' => $u, 'stu' => $stu ? my_student() : null, 'full' => self::fullEditOn()]);
    }

    private function password(array $u): void
    {
        $new = is_string($_POST['new'] ?? null) ? $_POST['new'] : '';
        if (!password_verify(is_string($_POST['old'] ?? null) ? $_POST['old'] : '', $u['password'])) throw new \RuntimeException('Current password is wrong.');
        if (strlen($new) < 8) throw new \RuntimeException('New password must be at least 8 characters.');
        if ($new !== ($_POST['new2'] ?? '')) throw new \RuntimeException('New passwords do not match.');
        ex("UPDATE users SET password=? WHERE id=?", [password_hash($new, PASSWORD_DEFAULT), (int)$u['id']]);
        audit('password_change'); flash('success', 'Password changed.');
    }

    /** Validated email: '' allowed (removes it), otherwise valid + not used by another account / student */
    public static function cleanEmail(string $email, int $userId, ?int $studentId): ?string
    {
        $email = mb_strtolower(trim($email));
        if ($email === '') return null;
        if (mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Email address is not valid. Example: name@gmail.com');
        if (qv("SELECT 1 FROM users WHERE LOWER(email)=? AND id<>?", [$email, $userId]) || ($studentId && qv("SELECT 1 FROM students WHERE LOWER(email)=? AND id<>?", [$email, $studentId])))
            throw new \RuntimeException('This email is already used by another account. Please use your own email.');
        return $email;
    }

    public static function cleanPhone(string $p): ?string
    {
        $p = trim($p);
        if ($p === '') return null;
        if (!preg_match('/^[0-9+\-\s()\/]{7,40}$/', $p)) throw new \RuntimeException('Phone number is not valid. Example: 0300-1234567');
        return $p;
    }

    private function saveStaff(array $u): void
    {
        $name = mb_substr(post('full_name'), 0, 120);
        if ($name === '') throw new \RuntimeException('Name is required.');
        $email = self::cleanEmail(post('email'), (int)$u['id'], null); $phone = self::cleanPhone(post('phone'));
        $photo = save_image('photo', 'users', 600, false, 0.78);
        ex("UPDATE users SET full_name=?, email=?, phone=?" . ($photo ? ", photo=?" : "") . " WHERE id=?", array_merge([$name, $email, $phone], $photo ? [$photo] : [], [(int)$u['id']]));
        audit('profile_update', $u['username'] . ($email !== $u['email'] ? ' email: ' . ($u['email'] ?: '-') . ' -> ' . ($email ?: '-') : ''));
        flash('success', 'Profile updated.');
    }

    private function saveStudent(array $u, array $s): void
    {
        $sid = (int)$s['id'];
        $set = ['email' => self::cleanEmail(post('email'), (int)$u['id'], $sid), 'phone' => self::cleanPhone(post('phone'))];
        if (self::fullEditOn()) {
            $name = mb_substr(post('name'), 0, 120);
            if ($name === '') throw new \RuntimeException('Your name is required.');
            $cnic = trim(post('cnic'));
            if ($cnic !== '' && !preg_match('/^[0-9]{5}-?[0-9]{7}-?[0-9]$/', $cnic)) throw new \RuntimeException('CNIC / B-Form must be 13 digits, e.g. 45102-1234567-1');
            $dob = post('dob');
            if ($dob !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) || $dob > date('Y-m-d') || $dob < '1940-01-01')) throw new \RuntimeException('Date of birth is not valid.');
            $set += ['name' => $name, 'father_name' => nul(mb_substr(post('father_name'), 0, 120)), 'cnic' => nul($cnic), 'dob' => nul($dob),
                     'gender' => in_array(post('gender'), ['Male', 'Female', 'Other'], true) ? post('gender') : ($s['gender'] ?: null), 'address' => nul(mb_substr(post('address'), 0, 250)),
                     'education' => edu_from_post()];
        }
        $photo = save_image('photo', 'students', 600, false, 0.78);
        if ($photo) $set['photo'] = $photo;

        $changed = [];
        foreach ($set as $k => $v) if ((string)($s[$k] ?? '') !== (string)$v) $changed[] = $k;
        if (!$changed) { flash('info', 'Nothing was changed.'); return; }
        // only the whitelisted columns above are written — fees / course / batch / status can never change here
        ex("UPDATE students SET " . implode(', ', array_map(fn($k) => "$k=?", array_keys($set))) . " WHERE id=?", array_merge(array_values($set), [$sid]));
        ex("UPDATE users SET email=?, phone=?" . (isset($set['name']) ? ', full_name=?' : '') . ($photo ? ', photo=?' : '') . " WHERE id=?",
           array_merge([$set['email'], $set['phone']], isset($set['name']) ? [$set['name']] : [], $photo ? [$photo] : [], [(int)$u['id']]));
        audit('student_profile_update', $s['student_no'] . ': ' . implode(', ', $changed) . (in_array('email', $changed, true) ? ' (email ' . ($s['email'] ?: '-') . ' -> ' . ($set['email'] ?: '-') . ')' : ''));
        flash('success', 'Profile updated' . (in_array('email', $changed, true) && $set['email'] ? '. Fee reminders and receipts will now go to <b>' . e($set['email']) . '</b>.' : '.'));
    }
}
