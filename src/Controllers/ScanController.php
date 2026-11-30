<?php
namespace App\Controllers;

use App\Core\Controller;
use App\Core\View;
use App\Security\RateLimiter;
use App\Services\IdVerify;

/** ID card QR: public verify page (anyone scanning with a phone camera) + staff scanner (camera or USB barcode scanner). */
final class ScanController extends Controller
{
    /** verify.php — public. Shows only what is printed on the card anyway (no fees / phone). */
    public function verify(): void
    {
        header('X-Robots-Tag: noindex');
        [$no, $k] = IdVerify::parse('?' . (string)($_SERVER['QUERY_STRING'] ?? ''));
        if (!RateLimiter::hit('verify:' . ip(), 60, 600)) { http_response_code(429); exit('Too many checks. Please wait a few minutes.'); }
        $s = IdVerify::check($no, $k) ? IdVerify::student($no) : null;
        if ($s) brand_course((int)$s['course_id']);
        $valid = $s && $s['status'] === 'active' && (!$s['valid_upto'] || $s['valid_upto'] >= date('Y-m-d'));
        // staff who scan with a phone go straight to the student's page
        if ($s && !empty($_SESSION['uid']) && can('students.view')) redirect('app/student_view.php?id=' . (int)$s['id']);
        echo View::render('scan/verify', ['s' => $s, 'valid' => $valid, 'signed' => IdVerify::check($no, $k), 'no' => $no]);
    }

    /** app/scan.php — staff scanner */
    public function index(): void
    {
        need('idcards.manage', 'fees.collect', 'students.view');
        if ($this->get('code') !== '') { $this->lookup($this->get('code')); return; }
        $this->page('Scan ID card', 'scan/index', [], '<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>');
    }

    private function lookup(string $code): void
    {
        [$no, $k] = IdVerify::parse($code);
        $s = IdVerify::student($no);
        if (!$s) { $this->json(['ok' => false, 'error' => 'No student with ID "' . $no . '"']); return; }
        $signed = $k === '' ? null : IdVerify::check($no, $k);
        audit('id_scan', $no . ($signed === false ? ' (FAKE signature)' : ''));
        $this->json(['ok' => true, 'signed' => $signed, 'id' => (int)$s['id'], 'student_no' => $s['student_no'], 'name' => $s['name'], 'father' => $s['father_name'], 'gender' => $s['gender'],
            'course' => $s['course_name'], 'batch' => $s['batch_name'], 'status' => $s['status'], 'photo' => $s['photo'] ? img($s['photo']) : '', 'valid_upto' => dfmt($s['valid_upto']),
            'expired' => $s['valid_upto'] && $s['valid_upto'] < date('Y-m-d'), 'fee' => money($s['fee']), 'paid' => money($s['paid']), 'remaining' => money($s['remaining']),
            'overdue' => money($s['overdue']), 'has_overdue' => (float)$s['overdue'] > 0, 'next_due' => dfmt($s['next_due']), 'cur' => cur(),
            'can_collect' => can('fees.collect') && (float)$s['remaining'] > 0]);
    }
}
