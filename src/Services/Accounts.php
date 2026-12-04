<?php
namespace App\Services;

/**
 * Login accounts: find the account for what a person types (username, email, Student ID), create / reset passwords
 * (automatic or a password the admin types), and show the login details with Copy + WhatsApp buttons.
 * Passwords are stored only as secure hashes — nobody (not even the admin) can read an old password; reset it instead.
 */
final class Accounts
{
    public const MIN_LEN = 6;

    /**
     * Find the login for "username / email / Student ID". Returns [userRow|null, problem]
     * problem: '' | 'no_login' (student exists but has no portal account yet)
     */
    public static function resolve(string $id): array
    {
        $id = trim($id);
        if ($id === '') return [null, ''];
        $u = q1("SELECT * FROM users WHERE username=? OR (email IS NOT NULL AND email<>'' AND email=?) ORDER BY username=? DESC LIMIT 1", [$id, $id, $id]);
        if ($u) return [$u, ''];
        $s = q1("SELECT id, user_id FROM students WHERE student_no=? OR (email IS NOT NULL AND email<>'' AND email=?) ORDER BY student_no=? DESC LIMIT 1", [$id, $id, $id]);
        if ($s && $s['user_id']) return [q1("SELECT * FROM users WHERE id=?", [(int)$s['user_id']]), ''];
        return [null, $s ? 'no_login' : ''];
    }

    /** 'auto' → easy-to-read random password; 'custom' → the admin's own password (validated) */
    public static function choosePassword(string $mode, string $custom): string
    {
        if ($mode !== 'custom') {
            $c = 'abcdefghjkmnpqrstuvwxyz23456789';                // no 0/o/1/l/i — easy to read and type
            $p = ''; for ($i = 0; $i < 8; $i++) $p .= $c[random_int(0, strlen($c) - 1)];
            return $p;
        }
        $custom = trim($custom);
        if (mb_strlen($custom) < self::MIN_LEN) throw new \RuntimeException('Password must be at least ' . self::MIN_LEN . ' characters.');
        if (mb_strlen($custom) > 64) throw new \RuntimeException('Password is too long (max 64).');
        return $custom;
    }

    /** Create the student's portal login (or reset its password). Email / phone / name are copied from the student record. Returns user id. */
    public static function setStudentLogin(array $s, string $pw): int
    {
        $hash = password_hash($pw, PASSWORD_DEFAULT);
        $email = !empty($s['email']) && !qv("SELECT 1 FROM users WHERE email=? AND id<>?", [$s['email'], (int)($s['user_id'] ?? 0)]) ? $s['email'] : null;
        $status = in_array($s['status'] ?? 'active', ['inactive', 'dropped'], true) ? 'disabled' : 'active';
        if (!empty($s['user_id']) && qv("SELECT 1 FROM users WHERE id=?", [(int)$s['user_id']])) {
            ex("UPDATE users SET password=?, email=COALESCE(?, email), phone=COALESCE(?, phone), status=? WHERE id=?", [$hash, $email, $s['phone'] ?: null, $status, (int)$s['user_id']]);
            $uid = (int)$s['user_id'];
        } else {
            $rid = (int)qv("SELECT id FROM roles WHERE slug='student'");
            $uid = (int)qv("SELECT id FROM users WHERE username=?", [$s['student_no']]);
            if ($uid) ex("UPDATE users SET password=?, role_id=?, full_name=?, email=COALESCE(?, email), phone=?, status=? WHERE id=?", [$hash, $rid, $s['name'], $email, $s['phone'] ?: null, $status, $uid]);
            else $uid = (int)ex("INSERT INTO users (username,email,password,full_name,phone,role_id,photo,status) VALUES (?,?,?,?,?,?,?,?)", [$s['student_no'], $email, $hash, $s['name'], $s['phone'] ?: null, $rid, $s['photo'] ?? null, $status]);
            ex("UPDATE students SET user_id=? WHERE id=?", [$uid, (int)$s['id']]);
        }
        ex("DELETE FROM login_attempts WHERE username IN (?,?)", [$s['student_no'], (string)($s['email'] ?? '')]);   // remove any lock
        return $uid;
    }

    /** Login details box (shown after every create / reset) with Copy, WhatsApp and Print */
    public static function credentialsHtml(string $name, string $username, string $pw, ?string $phone = null, string $extraLogin = ''): string
    {
        $url = site_url() . 'login.php';
        $msg = "Assalam-o-Alaikum $name,\nYour " . S('site_name') . " portal login:\nLink: $url\nUsername: $username" . ($extraLogin ? "\n(or $extraLogin)" : '') . "\nPassword: $pw\nPlease change your password after login.";
        $wa = WhatsApp::link($phone, $msg);
        $id = 'cr' . bin2hex(random_bytes(3));
        return "<div class='cred-box' id='$id'><div class='fw-semibold mb-1'><i class='bi bi-key-fill'></i> Login details for " . e($name) . "</div>"
            . "<div>Username: <code class='fs-6'>" . e($username) . "</code>" . ($extraLogin ? " <small class='text-muted'>(or " . e($extraLogin) . ")</small>" : '') . "</div>"
            . "<div>Password: <code class='fs-5 user-select-all'>" . e($pw) . "</code></div><div class='small text-muted'>Login page: " . e($url) . "</div>"
            . "<div class='d-flex flex-wrap gap-2 mt-2'><button type='button' class='btn btn-sm btn-outline-dark' onclick=\"navigator.clipboard.writeText(" . e(json_encode($msg)) . ");this.innerHTML='Copied ✓'\"><i class='bi bi-clipboard'></i> Copy</button>"
            . ($wa ? "<a class='btn btn-sm btn-success' target='_blank' rel='noopener' href='" . e($wa) . "'><i class='bi bi-whatsapp'></i> Send on WhatsApp</a>" : '')
            . "<button type='button' class='btn btn-sm btn-outline-secondary' onclick=\"var w=window.open('','_blank');w.document.write('<pre style=&quot;font:16px monospace;padding:20px&quot;>'+document.getElementById('$id').dataset.slip+'</pre>');w.print()\"><i class='bi bi-printer'></i> Print slip</button></div>"
            . "<script>document.getElementById('$id').dataset.slip=" . json_encode(htmlspecialchars($msg, ENT_QUOTES)) . ";</script></div>";
    }

    /** The "Auto / My own password" chooser used in every reset / create form */
    public static function chooserHtml(string $prefix = 'pw'): string
    {
        $r = $prefix . bin2hex(random_bytes(2));
        return "<div class='pw-chooser'><div class='btn-group btn-group-sm mb-2' role='group'>"
            . "<input type='radio' class='btn-check' name='pw_mode' value='auto' id='{$r}a' checked onchange=\"document.getElementById('{$r}c').classList.add('d-none')\"><label class='btn btn-outline-secondary' for='{$r}a'><i class='bi bi-magic'></i> Auto password</label>"
            . "<input type='radio' class='btn-check' name='pw_mode' value='custom' id='{$r}m' onchange=\"var x=document.getElementById('{$r}c');x.classList.remove('d-none');x.querySelector('input').focus()\"><label class='btn btn-outline-secondary' for='{$r}m'><i class='bi bi-pencil'></i> My own password</label></div>"
            . "<div id='{$r}c' class='d-none mb-2'><input name='pw_custom' class='form-control form-control-sm' minlength='" . self::MIN_LEN . "' maxlength='64' autocomplete='new-password' placeholder='Type the password you want (min " . self::MIN_LEN . ")'></div></div>";
    }
}
