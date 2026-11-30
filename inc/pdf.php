<?php
// PDF helpers on top of FPDF (Latin text; Urdu script is not supported by FPDF core fonts)
require_once ROOT . '/vendor/fpdf/fpdf.php';
if (!defined('POWERED_BY')) define('POWERED_BY', 'Powered by Techlancepvt.com  |  info@techlancepvt.com  |  03011188861');

function pt($s): string { $s = (string)$s; $r = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s); return $r === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $r; }
function hex2rgb(string $h): array { $h = ltrim($h, '#'); return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))]; }
function pdf_img(FPDF $p, ?string $rel, float $x, float $y, float $w, float $h = 0): bool {
    if (!$rel) return false; $f = ROOT . '/uploads/' . $rel; if (!is_file($f)) return false;
    try { $p->Image($f, $x, $y, $w, $h); return true; } catch (Throwable $e) { return false; }
}
/** FPDF + rounded boxes, dashed lines and rotated text */
class TPDF extends FPDF {
    protected $angle = 0;
    function RoundedRect($x, $y, $w, $h, $r, $style = '') {
        $k = $this->k; $hp = $this->h;
        $op = $style == 'F' ? 'f' : (($style == 'FD' || $style == 'DF') ? 'B' : 'S');
        $MyArc = 4 / 3 * (sqrt(2) - 1);
        $this->_out(sprintf('%.2F %.2F m', ($x + $r) * $k, ($hp - $y) * $k));
        $xc = $x + $w - $r; $yc = $y + $r; $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - $y) * $k));
        $this->_arc($xc + $r * $MyArc, $yc - $r, $xc + $r, $yc - $r * $MyArc, $xc + $r, $yc);
        $xc = $x + $w - $r; $yc = $y + $h - $r; $this->_out(sprintf('%.2F %.2F l', ($x + $w) * $k, ($hp - $yc) * $k));
        $this->_arc($xc + $r, $yc + $r * $MyArc, $xc + $r * $MyArc, $yc + $r, $xc, $yc + $r);
        $xc = $x + $r; $yc = $y + $h - $r; $this->_out(sprintf('%.2F %.2F l', $xc * $k, ($hp - ($y + $h)) * $k));
        $this->_arc($xc - $r * $MyArc, $yc + $r, $xc - $r, $yc + $r * $MyArc, $xc - $r, $yc);
        $xc = $x + $r; $yc = $y + $r; $this->_out(sprintf('%.2F %.2F l', ($x) * $k, ($hp - $yc) * $k));
        $this->_arc($xc - $r, $yc - $r * $MyArc, $xc - $r * $MyArc, $yc - $r, $xc, $yc - $r);
        $this->_out($op);
    }
    protected function _arc($x1, $y1, $x2, $y2, $x3, $y3) {
        $h = $this->h; $this->_out(sprintf('%.2F %.2F %.2F %.2F %.2F %.2F c ', $x1 * $this->k, ($h - $y1) * $this->k, $x2 * $this->k, ($h - $y2) * $this->k, $x3 * $this->k, ($h - $y3) * $this->k));
    }
    function SetDash($black = null, $white = null) { $this->_out($black !== null ? sprintf('[%.3F %.3F] 0 d', $black * $this->k, $white * $this->k) : '[] 0 d'); }
    function Rotate($angle, $x = -1, $y = -1) {
        if ($x == -1) $x = $this->x; if ($y == -1) $y = $this->y;
        if ($this->angle != 0) $this->_out('Q');
        $this->angle = $angle;
        if ($angle != 0) { $a = $angle * M_PI / 180; $c = cos($a); $s = sin($a); $cx = $x * $this->k; $cy = ($this->h - $y) * $this->k;
            $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $c, $s, -$s, $c, $cx, $cy, -$cx, -$cy)); }
    }
    function _endpage() { if ($this->angle != 0) { $this->angle = 0; $this->_out('Q'); } parent::_endpage(); }
    /** Text that shrinks its font until it fits the width */
    function FitCell($w, $h, $txt, $align = 'L', $minSize = 5) {
        $orig = $this->FontSizePt; $size = $orig; while ($size > $minSize && $this->GetStringWidth($txt) > $w - 1) { $size -= 0.25; $this->SetFontSize($size); }
        $this->Cell($w, $h, $txt, 0, 0, $align); $this->SetFontSize($orig);
    }
}
/** Place an image inside a box. $mode 'contain' keeps all of it, 'cover' fills the box (centre-crop via GD). */
/** Re-save an image with GD so FPDF can read it (fixes interlaced / 16-bit PNG, CMYK or progressive files, WEBP, GIF) */
function pdf_safe_file(string $f): ?string {
    if (!function_exists('imagecreatefromstring')) return null;
    $cache = ROOT . '/storage/cache'; if (!is_dir($cache)) @mkdir($cache, 0755, true);
    $out = $cache . '/s' . md5($f . @filemtime($f)) . '.png'; if (is_file($out)) return $out;
    $im = @imagecreatefromstring((string)@file_get_contents($f)); if (!$im) return null;
    if (!imageistruecolor($im)) imagepalettetotruecolor($im);
    imagealphablending($im, false); imagesavealpha($im, true); imageinterlace($im, false);
    return @imagepng($im, $out) ? $out : null;
}
function pdf_img_box(FPDF $p, ?string $rel, float $x, float $y, float $w, float $h, string $mode = 'contain'): bool {
    if (!$rel) return false; $f = ROOT . '/uploads/' . $rel; if (!is_file($f)) return false;
    $info = @getimagesize($f);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true) || ($info[2] === IMAGETYPE_JPEG && ($info['channels'] ?? 3) === 4)) { $sf = pdf_safe_file($f); if (!$sf) return false; $f = $sf; }
    try { return pdf_img_box_file($p, $f, $rel, $x, $y, $w, $h, $mode); }
    catch (Throwable $e) { $sf = pdf_safe_file($f); if (!$sf || $sf === $f) return false; try { return pdf_img_box_file($p, $sf, $rel, $x, $y, $w, $h, $mode); } catch (Throwable $e2) { return false; } }
}
function pdf_img_box_file(FPDF $p, string $f, string $rel, float $x, float $y, float $w, float $h, string $mode): bool {
    $info = @getimagesize($f); if (!$info || !$info[0]) return false;
    $T = $info[2] === IMAGETYPE_PNG ? 'PNG' : ($info[2] === IMAGETYPE_GIF ? 'GIF' : 'JPG');   // real format, not the file extension
    {
        if ($mode === 'cover' && function_exists('imagecreatetruecolor')) {
            $want = $w / $h; $have = $info[0] / $info[1];
            if (abs($want - $have) > 0.02) {
                $cache = ROOT . '/storage/cache'; if (!is_dir($cache)) @mkdir($cache, 0755, true);
                $out = $cache . '/' . md5($rel . filemtime($f) . round($want, 3)) . '.jpg';
                if (!is_file($out)) {
                    $src = match ($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($f), IMAGETYPE_PNG => @imagecreatefrompng($f), default => false };
                    if ($src) {
                        [$sw, $sh] = [$info[0], $info[1]];
                        if ($have > $want) { $cw = (int)($sh * $want); $ch = $sh; $sx = (int)(($sw - $cw) / 2); $sy = 0; }
                        else { $cw = $sw; $ch = (int)($sw / $want); $sx = 0; $sy = (int)(($sh - $ch) * 0.3); }
                        $dst = imagecreatetruecolor(min(600, $cw), (int)(min(600, $cw) / $want)); imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, imagesx($dst), imagesy($dst), $cw, $ch); imagejpeg($dst, $out, 88);
                    }
                }
                if (is_file($out)) { $p->Image($out, $x, $y, $w, $h, 'JPG'); return true; }
            }
            $p->Image($f, $x, $y, $w, $h, $T); return true;
        }
        $r = min($w / $info[0], $h / $info[1]); $iw = $info[0] * $r; $ih = $info[1] * $r;
        $p->Image($f, $x + ($w - $iw) / 2, $y + ($h - $ih) / 2, $iw, $ih, $T); return true;
    }
}
/** 125000 -> "One Lakh Twenty Five Thousand" */
function amount_words(float $n): string {
    $n = (int)round($n); if ($n === 0) return 'Zero';
    $o = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    $t = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];
    $two = fn($x) => $x < 20 ? $o[$x] : trim($t[intdiv($x, 10)] . ' ' . $o[$x % 10]);
    $three = fn($x) => trim(($x >= 100 ? $o[intdiv($x, 100)] . ' Hundred ' : '') . $two($x % 100));
    $parts = []; foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$v, $w]) if ($n >= $v) { $parts[] = ($v === 10000000 ? amount_words(intdiv($n, $v)) : $two(intdiv($n, $v))) . " $w"; $n %= $v; }
    if ($n) $parts[] = $three($n);
    return trim(implode(' ', $parts));
}
/** Everything a receipt shows (shared by PDF and HTML) */
function receipt_data(int $pid): ?array {
    $r = payment_full($pid); if (!$r) return null;
    $s = q1("SELECT st.total_fee, st.discount, st.net_fee, st.shift_id, sh.name shift_name FROM students st LEFT JOIN shifts sh ON sh.id=st.shift_id WHERE st.id=?", [(int)$r['student_id']]);
    $f = fin((int)$r['student_id']);
    $paidUpto = (float)qv("SELECT COALESCE(SUM(amount),0) FROM payments WHERE student_id=? AND voided=0 AND id<=?", [(int)$r['student_id'], $pid]);
    $r['fee_total'] = (float)($s['total_fee'] ?? $f['fee']); $r['fee_discount'] = (float)($s['discount'] ?? 0); $r['fee_net'] = (float)$f['fee'];
    $r['paid_before'] = max(0, $paidUpto - ($r['voided'] ? 0 : (float)$r['amount']));
    $r['paid_upto'] = $paidUpto; $r['balance'] = max(0, $r['fee_net'] - $paidUpto);
    $r['shift_name'] = $s['shift_name'] ?? '';
    $labels = array_column(qa("SELECT i.label FROM payment_allocations a JOIN fee_installments i ON i.id=a.installment_id WHERE a.payment_id=? ORDER BY i.seq", [$pid]), 'label');
    $nums = []; $of = null; foreach ($labels as $l) if (preg_match('#^Installment (\d+)/(\d+)$#', $l, $m)) { $nums[] = (int)$m[1]; $of = $m[2]; }
    if ($nums && count($nums) === count($labels)) {
        $r['for'] = count($nums) === 1 ? "Installment {$nums[0]} of $of" : (max($nums) - min($nums) + 1 === count($nums) ? 'Installments ' . min($nums) . '-' . max($nums) . " of $of" : 'Installments ' . implode(', ', $nums) . " of $of");
    } else $r['for'] = implode(', ', $labels);
    $r['next_due'] = $f['next_due'];
    return $r;
}
const NAVY = [27, 58, 92]; const TEAL = [13, 115, 119]; const GOLD = [244, 168, 37];

function pdf_out(FPDF $p, string $name, string $dest) { return $dest === 'S' ? $p->Output('S') : $p->Output($dest, $name); }

/** Draw one receipt in a 210 x 148 box starting at $y0. */
function receipt_draw(TPDF $p, array $r, float $y0, string $copy, bool $simple = false): void {
    [$NR, $NG, $NB] = NAVY; [$TR, $TG, $TB] = TEAL; $L = 10; $W = 190;
    // header
    $p->SetFillColor($NR, $NG, $NB); $p->Rect(0, $y0, 210, 2.2, 'F');
    $hasLogo = pdf_img_box($p, S('logo'), $L, $y0 + 6, 24, 22);
    $p->SetTextColor($NR, $NG, $NB); $p->SetFont('Helvetica', 'B', 17); $p->SetXY($L + 26, $y0 + 7); $p->FitCell($W - 52, 8, pt(S('site_name', 'Technical College')), 'C', 10);
    $p->SetTextColor(90); $p->SetFont('Helvetica', '', 8.5); $p->SetXY($L + 26, $y0 + 15.5); $p->FitCell($W - 52, 4.5, pt(S('address')), 'C', 6);
    $contact = trim(implode('   ', array_filter([S('phone') ? 'Ph: ' . S('phone') : '', S('email'), S('site_url') ? preg_replace('#^https?://|/$#', '', S('site_url')) : ''])));
    $p->SetXY($L + 26, $y0 + 20); $p->FitCell($W - 52, 4.5, pt($contact), 'C', 6);
    if (S('ntn')) { $p->SetXY($L + 26, $y0 + 24.5); $p->SetFont('Helvetica', '', 7.5); $p->Cell($W - 52, 4, pt('NTN: ' . S('ntn')), 0, 0, 'C'); }
    // copy label (top-right)
    $p->SetFillColor($TR, $TG, $TB); $p->RoundedRect($L + $W - 30, $y0 + 6, 30, 6, 1.5, 'F');
    $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 7.5); $p->SetXY($L + $W - 30, $y0 + 6); $p->Cell(30, 6, strtoupper($copy), 0, 0, 'C');
    $p->SetDrawColor($NR, $NG, $NB); $p->SetLineWidth(0.6); $p->Line($L, $y0 + 30, $L + $W, $y0 + 30); $p->SetLineWidth(0.2);
    // title
    $p->SetFillColor($NR, $NG, $NB); $p->RoundedRect(80, $y0 + 33, 50, 8, 2, 'F');
    $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 11.5); $p->SetXY(80, $y0 + 33); $p->Cell(50, 8, 'FEE RECEIPT', 0, 0, 'C');
    // info grid
    $rows = [[['Receipt No', $r['receipt_no']], ['Date', dfmt($r['paid_on'], 'd M Y')]],
             [['Student ID', $r['student_no']], ['Course', $r['course_name']]],
             [['Student Name', $r['student_name']], ['Batch / Shift', trim(($r['batch_name'] ?: '-') . ($r['shift_name'] ? ' / ' . $r['shift_name'] : ''))]],
             [["Father's Name", $r['father_name'] ?: '-'], ['Payment Mode', $r['method'] . ($r['reference'] ? ' (' . $r['reference'] . ')' : '')]]];
    $y = $y0 + 45; $cw = $W / 2;
    $p->SetDrawColor(215, 222, 230); $p->SetFillColor(246, 248, 251); $p->RoundedRect($L, $y, $W, 28, 1.5, 'DF');
    foreach ($rows as $i => $pair) {
        foreach ($pair as $j => [$k, $v]) {
            $x = $L + $j * $cw;
            $p->SetXY($x + 3, $y + 1 + $i * 6.6); $p->SetFont('Helvetica', '', 7.5); $p->SetTextColor(120); $p->Cell(25, 6, pt($k));
            $p->SetFont('Helvetica', 'B', 9); $p->SetTextColor(20); $p->FitCell($cw - 30, 6, pt($v), 'L', 6);
        }
        if ($i < 3) { $p->SetDrawColor(225, 230, 236); $p->Line($L + 2, $y + 7.6 + $i * 6.6, $L + $W - 2, $y + 7.6 + $i * 6.6); }
    }
    $p->SetDrawColor(225, 230, 236); $p->Line($L + $cw, $y + 2, $L + $cw, $y + 26);
    // fee table (left) + amount box (right)
    $y = $y0 + 76; $tw = 118;
    $p->SetFillColor($NR, $NG, $NB); $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 8.5); $p->SetXY($L, $y);
    $p->Cell($tw - 40, 6, '  Fee Detail', 0, 0, 'L', true); $p->Cell(40, 6, 'Amount (' . pt(cur()) . ')  ', 0, 1, 'R', true);
    if ($simple) { $lines = [['Fee received' . ($r['for'] ? ' - ' . mb_strimwidth($r['for'], 0, 40, '..') : ''), (float)$r['amount']]]; if ($r['remarks']) $lines[] = ['Remarks: ' . mb_strimwidth($r['remarks'], 0, 50, '..'), null]; $lines[] = ['Total received', (float)$r['amount']]; }
    else {
    $lines = [['Total course fee', $r['fee_total']]];
    if ($r['fee_discount'] > 0) $lines[] = ['Discount / scholarship', -$r['fee_discount']];
    $lines[] = ['Net payable fee', $r['fee_net']]; $lines[] = ['Paid before this receipt', $r['paid_before']];
    $lines[] = ['This payment' . ($r['for'] ? ' (' . mb_strimwidth($r['for'], 0, 34, '..') . ')' : ''), (float)$r['amount']];
    $lines[] = ['Remaining balance', $r['balance']]; }
    $p->SetFont('Helvetica', '', 8.5); $fill = false;
    foreach ($lines as $i => [$k, $v]) {
        $last = $i === count($lines) - 1; $this_ = str_starts_with($k, 'This payment');
        $p->SetFillColor(244, 247, 250); $p->SetTextColor(40); $p->SetFont('Helvetica', $last || $this_ ? 'B' : '', 8.5);
        if ($last && !$simple) $p->SetTextColor($v > 0 ? 190 : 20, $v > 0 ? 30 : 120, $v > 0 ? 30 : 50);
        $p->SetX($L); $p->Cell($tw - 40, 5.4, '  ' . pt($k), 'B', 0, 'L', $fill); $p->Cell(40, 5.4, $v === null ? '' : ($v < 0 ? '- ' : '') . money(abs($v)) . '  ', 'B', 1, 'R', $fill); $fill = !$fill;
    }
    $bx = $L + $tw + 6; $bw = $W - $tw - 6;
    $p->SetFillColor($TR, $TG, $TB); $p->RoundedRect($bx, $y, $bw, 26, 2.5, 'F');
    $p->SetTextColor(255); $p->SetFont('Helvetica', '', 8.5); $p->SetXY($bx, $y + 3); $p->Cell($bw, 5, 'AMOUNT RECEIVED', 0, 2, 'C');
    $p->SetFont('Helvetica', 'B', 18); $p->SetXY($bx + 2, $y + 9.5); $p->FitCell($bw - 4, 9, pt(cur() . ' ' . money($r['amount'])), 'C', 10);
    $p->SetFont('Helvetica', '', 7); $p->SetXY($bx, $y + 19.5); $p->Cell($bw, 4, $simple ? 'With thanks' : ($r['balance'] > 0 ? pt('Next due: ' . dfmt($r['next_due'])) : 'FEE FULLY PAID'), 0, 0, 'C');
    $y += 6 + count($lines) * 5.4 + 2;
    $p->SetTextColor(60); $p->SetFont('Helvetica', 'BI', 8); $p->SetXY($L, $y); $p->FitCell($W, 5, pt('In words: Rupees ' . amount_words((float)$r['amount']) . ' Only'), 'L', 6);
    if ($r['tax_amount'] > 0 && S('tax_mode') === 'inclusive') { $p->SetFont('Helvetica', 'I', 7.5); $p->SetXY($L + $tw + 6, $y); $p->Cell($bw, 5, pt('Incl. ' . S('tax_name', 'Tax') . ' ' . (float)$r['tax_rate'] . '%: ' . money($r['tax_amount'])), 0, 0, 'R'); }
    // signatures
    $y = $y0 + 125;
    $p->SetTextColor(70); $p->SetFont('Helvetica', '', 8); $p->SetXY($L, $y - 1); $p->Cell(70, 5, pt('Received by: ' . ($r['collector'] ?: '-')));
    $p->SetDrawColor(120); $p->Line($L + 72, $y + 3, $L + 118, $y + 3); $p->Line($L + 144, $y + 3, $L + $W, $y + 3);
    $p->SetXY($L + 72, $y + 3.5); $p->SetFont('Helvetica', '', 7); $p->Cell(46, 4, 'Office stamp', 0, 0, 'C'); $p->SetXY($L + 144, $y + 3.5); $p->Cell(46, 4, 'Authorized signature', 0, 0, 'C');
    $p->SetTextColor(130); $p->SetFont('Helvetica', 'I', 7); $p->SetXY($L, $y + 8.5); $p->FitCell($W, 4, pt(S('receipt_footer', 'This is a computer generated receipt. Fees once paid are non-refundable.')), 'C', 5.5);
    // powered-by band
    $p->SetFillColor($NR, $NG, $NB); $p->Rect(0, $y0 + 141, 210, 6, 'F');
    $p->SetTextColor(255); $p->SetFont('Helvetica', '', 7.5); $p->SetXY(0, $y0 + 141); $p->Cell(210, 6, POWERED_BY, 0, 0, 'C');
    // VOID watermark
    if ($r['voided']) {
        $p->SetTextColor(220, 40, 40); $p->SetFont('Helvetica', 'B', 60); $p->Rotate(20, 105, $y0 + 85); $p->Text(62, $y0 + 95, 'VOID'); $p->Rotate(0);
        $p->SetFont('Helvetica', 'B', 8); $p->SetXY($L, $y0 + 41); $p->Cell($W, 4, pt('VOID: ' . $r['void_reason']), 0, 0, 'C');
    }
    $p->SetTextColor(0);
}

/** $layout 'a4' = Student + Office copy on one A4, 'single' = only the Student copy (top half of A4), 'a5' = single copy on A5 (email).
 *  $simple = true: shows only this payment (no total fee / paid before / remaining). */
function receipt_pdf(int $pid, string $dest = 'I', string $layout = 'a4', bool $simple = false) {
    $r = receipt_data($pid); if (!$r) die('Receipt not found');
    $__b = brand_student((int)$r['student_id']);      // institute name / logo of the student's course
    if ($layout === 'a5') { $p = new TPDF('L', 'mm', 'A5'); $p->SetAutoPageBreak(false); $p->AddPage(); receipt_draw($p, $r, 0, 'Student Copy', $simple); }
    else {
        $p = new TPDF('P', 'mm', 'A4'); $p->SetAutoPageBreak(false); $p->AddPage();
        receipt_draw($p, $r, 0, 'Student Copy', $simple);
        if ($layout !== 'single') { receipt_draw($p, $r, 149.5, 'Office Copy', $simple); $p->SetDrawColor(150); $p->SetDash(2, 1.5); $p->Line(4, 148.5, 206, 148.5); $p->SetDash(); }
        else { $p->SetDrawColor(170); $p->SetDash(2, 1.5); $p->Line(4, 148.5, 206, 148.5); $p->SetDash(); }
    }
    $p->SetTitle('Receipt ' . $r['receipt_no']);
    $res = pdf_out($p, $r['receipt_no'] . '.pdf', $dest); brand_use($__b); return $res;
}

/** Generic landscape table PDF. $widthsHint optional relative widths. */
function table_pdf(string $title, array $heads, array $rows, string $sub = '', array $totals = [], string $dest = 'D', string $file = 'report.pdf') {
    $p = new class('L', 'mm', 'A4') extends FPDF {
        public $ttl = ''; public $sub = '';
        function Header() { $this->SetFont('Helvetica', 'B', 13); $this->SetTextColor(27, 58, 92); $this->Cell(0, 7, pt(S('site_name', 'Technical College')), 0, 1);
            $this->SetFont('Helvetica', 'B', 11); $this->SetTextColor(0); $this->Cell(0, 6, pt($this->ttl), 0, 1);
            $this->SetFont('Helvetica', '', 8.5); $this->SetTextColor(110); $this->Cell(0, 5, pt($this->sub . '   Generated ' . date('d M Y H:i')), 0, 1); $this->Ln(2); $this->SetTextColor(0); }
        function Footer() { $this->SetY(-10); $this->SetFont('Helvetica', 'I', 8); $this->SetTextColor(130); $this->Cell(90, 5, 'Page ' . $this->PageNo(), 0, 0, 'L'); $this->Cell(0, 5, POWERED_BY, 0, 0, 'R'); }
    };
    $p->ttl = $title; $p->sub = $sub; $p->SetMargins(8, 8, 8); $p->SetAutoPageBreak(true, 14); $p->AddPage();
    $n = count($heads); $avail = 281;
    $max = array_fill(0, $n, 0);
    $p->SetFont('Helvetica', 'B', 8);
    foreach ($heads as $i => $h) $max[$i] = $p->GetStringWidth(pt($h)) + 4;
    $p->SetFont('Helvetica', '', 8);
    foreach (array_slice($rows, 0, 200) as $row) foreach (array_values($row) as $i => $c) $max[$i] = max($max[$i], min(70, $p->GetStringWidth(pt($c)) + 4));
    $sum = array_sum($max); $w = array_map(fn($m) => $m * $avail / max(1, $sum), $max);
    $head = function () use ($p, $heads, $w) { $p->SetFillColor(27, 58, 92); $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 8);
        foreach ($heads as $i => $h) $p->Cell($w[$i], 7, pt($h), 1, 0, 'L', true); $p->Ln(); $p->SetTextColor(0); $p->SetFont('Helvetica', '', 8); };
    $head(); $fill = false;
    foreach ($rows as $row) {
        if ($p->GetY() > 190) { $p->AddPage(); $head(); }
        $p->SetFillColor(244, 247, 250);
        foreach (array_values($row) as $i => $c) { $num = is_numeric(str_replace(',', '', (string)$c)) && $c !== ''; $p->Cell($w[$i], 6, pt(mb_strimwidth((string)$c, 0, (int)($w[$i] / 1.7), '..')), 1, 0, $num ? 'R' : 'L', $fill); }
        $p->Ln(); $fill = !$fill;
    }
    if ($totals) { $p->SetFont('Helvetica', 'B', 8); $p->SetFillColor(225, 232, 240); foreach (array_values($totals) as $i => $c) $p->Cell($w[$i], 7, pt($c), 1, 0, is_numeric(str_replace(',', '', (string)$c)) && $c !== '' ? 'R' : 'L', true); $p->Ln(); }
    return pdf_out($p, $file, $dest);
}

function csv_out(string $file, array $heads, array $rows, array $totals = []): void { App\Services\Export::csv($file, $heads, $rows, $totals); }

/** true if the logo can be drawn in PDFs (tested once on a scratch page) */
function logo_pdf_ok(): bool {
    static $c = []; $k = (string)S('logo'); if (isset($c[$k])) return $c[$k];
    if ($k === '') return $c[$k] = false;
    try { $t = new TPDF(); $t->AddPage(); return $c[$k] = pdf_img_box($t, $k, 0, 0, 10, 10); } catch (Throwable $e) { return $c[$k] = false; }
}
/** Logo on a white rounded tile (only drawn when the logo really works) */
function pdf_logo_tile(TPDF $p, float $x, float $y, float $size): bool {
    if (!logo_pdf_ok()) return false;
    $p->SetFillColor(255); $p->RoundedRect($x, $y, $size, $size, $size * 0.16, 'F');
    return pdf_img_box($p, S('logo'), $x + $size * 0.08, $y + $size * 0.08, $size * 0.84, $size * 0.84);
}
/** Draw a QR code (with white quiet zone) at x,y with the given total size in mm */
function pdf_qr(FPDF $p, string $text, float $x, float $y, float $size): void {
    try { $m = App\Services\QrCode::matrix($text); } catch (Throwable $e) { return; }
    $n = count($m); $q = 1; $cell = $size / ($n + 2 * $q);
    $p->SetFillColor(255); $p->Rect($x, $y, $size, $size, 'F'); $p->SetFillColor(0);
    foreach ($m as $r => $row) { $run = -1;
        foreach ($row as $c => $on) {
            if ($on && $run < 0) $run = $c;
            if ((!$on || $c === $n - 1) && $run >= 0) { $end = $on ? $c + 1 : $c; $p->Rect($x + ($run + $q) * $cell, $y + ($r + $q) * $cell, ($end - $run) * $cell + 0.01, $cell + 0.01, 'F'); $run = -1; }
        } }
}
/** HTML ID card (front + back) used on screen */
function idcard_html(array $s, bool $back = true): string {
    $__b = brand_course((int)($s['course_id'] ?? 0)); $h = _idcard_html($s, $back); brand_use($__b); return $h;
}
function _idcard_html(array $s, bool $back = true): string {
    $photo = $s['photo'] ? img($s['photo']) : '';
    $rows = [['Father', $s['father_name'] ?? ''], ['ID No', $s['student_no']], ['Course', $s['course_name']], ['Batch', $s['batch_name'] ?: '-'], ['Valid upto', dfmt($s['valid_upto'], 'M Y')]];
    $info = ''; foreach ($rows as [$k, $v]) if ($v !== '' && $v !== null) $info .= "<div><span>" . e($k) . "</span><b>" . e($v) . "</b></div>";
    $front = "<div class='idcard'><div class='idc-head'>" . (logo_url() ? "<img class='l' src='" . e(logo_url()) . "' alt=''><img class='r' src='" . e(logo_url()) . "' alt=''>" : '') . "<div class='idc-name'>" . e(S('site_name', 'Technical College')) . "</div>" . (S('tagline') ? "<div class='idc-tag'>" . e(S('tagline')) . "</div>" : '') . "<div class='idc-pill'>STUDENT ID CARD</div></div>
      <div class='idc-body'><div class='idc-photo'>" . ($photo ? "<img src='" . e($photo) . "' alt=''>" : "<i class='bi bi-person-fill'></i>") . "</div>
      <div class='idc-info'><div class='nm'>" . e($s['name']) . "</div>$info</div>" . (!empty($s['student_no']) ? "<div class='idc-qr' title='Scan to verify'>" . App\Services\QrCode::svg(App\Services\IdVerify::url($s['student_no']), 1) . "</div>" : '') . "</div>" . powered_by_html() . "</div>";
    if (!$back) return $front;
    $back = "<div class='idcard idc-back'><div class='idc-bh'>" . (logo_url() ? "<img src='" . e(logo_url()) . "' alt=''>" : '') . "<span>" . e(S('site_name', 'Technical College')) . "</span>" . (logo_url() ? "<img src='" . e(logo_url()) . "' alt=''>" : '') . "</div><div class='idc-terms'><b>Terms &amp; Conditions</b><ol><li>This card is the property of the institute and must be carried on campus.</li><li>Non-transferable. Report loss to the office immediately.</li><li>If found, please return to the address below.</li></ol>
      <div class='idc-addr'>" . e(S('address')) . "<br>" . e(trim('Ph: ' . S('phone') . '   ' . S('email'))) . "</div><div class='idc-sign'>Principal / Authorized signature</div></div>" . powered_by_html() . "</div>";
    return "<div class='idc-wrap'>$front$back</div>";
}

/** Front of a CR80 card (85.6 x 54 mm) at $x,$y */
function idcard_front(TPDF $p, array $s, float $x, float $y): void {
    [$NR, $NG, $NB] = NAVY; [$GR, $GG, $GB] = GOLD; $W = 85.6; $H = 54;
    $p->SetFillColor(255); $p->SetDrawColor(200); $p->SetLineWidth(0.15); $p->RoundedRect($x, $y, $W, $H, 3, 'DF');
    // header band: logo | institute name + tagline | logo
    $p->SetFillColor($NR, $NG, $NB); $p->RoundedRect($x, $y, $W, 19, 3, 'F'); $p->Rect($x, $y + 10, $W, 9, 'F');
    $lg = logo_pdf_ok(); $ls = 12.5; $pad = $lg ? $ls + 4.5 : 3;
    if ($lg) { pdf_logo_tile($p, $x + 3, $y + 2, $ls); pdf_logo_tile($p, $x + $W - 3 - $ls, $y + 2, $ls); }
    $tag = trim((string)S('tagline'));
    $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 9.5); $p->SetXY($x + $pad, $y + ($tag ? 3.2 : 5.2)); $p->FitCell($W - 2 * $pad, 5, pt(S('site_name', 'Technical College')), 'C', 5);
    if ($tag) { $p->SetFont('Helvetica', '', 5.8); $p->SetTextColor(220, 230, 240); $p->SetXY($x + $pad, $y + 8.6); $p->FitCell($W - 2 * $pad, 3.5, pt($tag), 'C', 4); }
    $p->SetFillColor($GR, $GG, $GB); $p->RoundedRect($x + $W / 2 - 17, $y + 16.2, 34, 5, 2.5, 'F');
    $p->SetTextColor($NR, $NG, $NB); $p->SetFont('Helvetica', 'B', 6.8); $p->SetXY($x + $W / 2 - 17, $y + 16.2); $p->Cell(34, 5, 'STUDENT ID CARD', 0, 0, 'C');
    // photo
    $p->SetFillColor($NR, $NG, $NB); $p->Rect($x + 4.2, $y + 22.6, 19.6, 24.6, 'F');
    $p->SetFillColor(238, 242, 247); $p->Rect($x + 4.6, $y + 23, 18.8, 23.8, 'F');
    if (!pdf_img_box($p, $s['photo'], $x + 4.6, $y + 23, 18.8, 23.8, 'cover')) { $p->SetTextColor(150); $p->SetFont('Helvetica', '', 6); $p->SetXY($x + 4.6, $y + 33); $p->Cell(18.8, 4, 'PHOTO', 0, 0, 'C'); }
    // details
    $p->SetTextColor($NR, $NG, $NB); $p->SetFont('Helvetica', 'B', 9); $p->SetXY($x + 26.5, $y + 22.6); $p->FitCell($W - 29, 4.5, pt($s['name']), 'L', 6);
    $ty = $y + 27.6;
    foreach ([["Father", $s['father_name'] ?? ''], ['ID No', $s['student_no']], ['Course', $s['course_name']], ['Batch', $s['batch_name'] ?: '-'], ['Valid upto', dfmt($s['valid_upto'], 'M Y')]] as [$k, $v]) {
        if ($v === '' || $v === null) continue;
        $p->SetXY($x + 26.5, $ty); $p->SetFont('Helvetica', '', 6); $p->SetTextColor(115); $p->Cell(12.5, 3.6, $k);
        $p->SetFont('Helvetica', 'B', 6.6); $p->SetTextColor(25); $p->FitCell($ty + 3.6 > $y + 31.6 ? $W - 57 : $W - 41, 3.6, pt($v), 'L', 4.5); $ty += 3.9;
    }
    // signed QR code (scan to verify the card) — bottom right
    if (!empty($s['student_no'])) pdf_qr($p, App\Services\IdVerify::url($s['student_no']), $x + $W - 16.4, $y + 31.6, 13.2);
    // footer band
    $p->SetFillColor($NR, $NG, $NB); $p->Rect($x, $y + 48.6, $W, 2.6, 'F'); $p->RoundedRect($x, $y + 48.6, $W, 5.4, 3, 'F');
    $p->SetTextColor(255); $p->SetFont('Helvetica', '', 4.6); $p->SetXY($x, $y + 49.3); $p->Cell($W, 4, POWERED_BY, 0, 0, 'C');
    $p->SetTextColor(0);
}
/** Back of the card */
function idcard_back(TPDF $p, array $s, float $x, float $y): void {
    [$NR, $NG, $NB] = NAVY; $W = 85.6; $H = 54;
    $p->SetFillColor(255); $p->SetDrawColor(200); $p->SetLineWidth(0.15); $p->RoundedRect($x, $y, $W, $H, 3, 'DF');
    $p->SetFillColor($NR, $NG, $NB); $p->RoundedRect($x, $y, $W, 9, 3, 'F'); $p->Rect($x, $y + 4, $W, 5, 'F');
    $lg = logo_pdf_ok(); $pad = $lg ? 11 : 2;
    if ($lg) { pdf_logo_tile($p, $x + 3, $y + 1.2, 6.6); pdf_logo_tile($p, $x + $W - 9.6, $y + 1.2, 6.6); }
    $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 7.5); $p->SetXY($x + $pad, $y + 2.2); $p->FitCell($W - 2 * $pad, 4.5, pt(S('site_name', 'Technical College')), 'C', 5);
    $p->SetTextColor($NR, $NG, $NB); $p->SetFont('Helvetica', 'B', 7); $p->SetXY($x + 4, $y + 10); $p->Cell($W - 8, 4, 'Terms & Conditions', 0, 0, 'C');
    $p->SetTextColor(50); $p->SetFont('Helvetica', '', 5.9); $p->SetXY($x + 5, $y + 14.5);
    $p->MultiCell($W - 10, 2.9, pt("1. This card is the property of the institute and must be carried on campus.\n2. Non-transferable. Report loss to the office immediately.\n3. If found, please return to the address below."), 0, 'L');
    $p->SetDrawColor(225); $p->Line($x + 5, $y + 25.6, $x + $W - 5, $y + 25.6);
    $p->SetFont('Helvetica', '', 5.9); $p->SetXY($x + 5, $y + 27); $p->MultiCell($W - 10, 2.9, pt(trim(S('address') . "\n" . trim((S('phone') ? 'Phone: ' . S('phone') : '') . (S('email') ? '   Email: ' . S('email') : '')))), 0, 'C');
    if (!empty($s['phone'])) { $p->SetFont('Helvetica', 'B', 6); $p->SetXY($x + 5, $y + 36.5); $p->Cell($W - 10, 3, pt('Student contact: ' . $s['phone']), 0, 0, 'C'); }
    $p->SetDrawColor(120); $p->Line($x + $W - 33, $y + 44.5, $x + $W - 6, $y + 44.5);
    $p->SetFont('Helvetica', '', 5); $p->SetTextColor(90); $p->SetXY($x + $W - 33, $y + 44.8); $p->Cell(27, 3, 'Principal / Authorized signature', 0, 0, 'C');
    $p->SetXY($x + 6, $y + 42); $p->Cell(30, 3, pt('Issued: ' . dfmt($s['admission_date'] ?? null, 'd M Y')));
    $p->SetFillColor($NR, $NG, $NB); $p->Rect($x, $y + 48.6, $W, 2.6, 'F'); $p->RoundedRect($x, $y + 48.6, $W, 5.4, 3, 'F');
    $p->SetTextColor(255); $p->SetFont('Helvetica', '', 4.6); $p->SetXY($x, $y + 49.3); $p->Cell($W, 4, POWERED_BY, 0, 0, 'C');
    $p->SetTextColor(0);
}
/** crop marks around a card so the print shop can cut accurately */
function crop_marks(TPDF $p, float $x, float $y, float $w, float $h): void {
    $p->SetDrawColor(160); $p->SetLineWidth(0.1); $m = 3; $g = 1;
    foreach ([[$x, $y], [$x + $w, $y], [$x, $y + $h], [$x + $w, $y + $h]] as [$cx, $cy]) {
        $dx = $cx == $x ? -1 : 1; $dy = $cy == $y ? -1 : 1;
        $p->Line($cx + $dx * $g, $cy, $cx + $dx * ($g + $m), $cy); $p->Line($cx, $cy + $dy * $g, $cx, $cy + $dy * ($g + $m));
    }
}
/**
 * ID cards. $layout 'a4' (default): A4 sheet, every row = front + back of one student (4 students per page) — print at 100% / "Actual size".
 *          'card': one card per page (85.6 x 54 mm) for PVC card printers.
 */
function idcard_pdf(array $students, string $dest = 'I', string $file = 'id-cards.pdf', string $layout = 'a4') {
    if ($layout === 'card') {
        $p = new TPDF('L', 'mm', [85.6, 54]); $p->SetAutoPageBreak(false); $p->SetMargins(0, 0, 0);
        $__b = brand_use([]);
        foreach ($students as $s) { brand_course((int)($s['course_id'] ?? 0)); $p->AddPage(); idcard_front($p, $s, 0, 0); $p->AddPage(); idcard_back($p, $s, 0, 0); }
        brand_use($__b); return pdf_out($p, $file, $dest);
    }
    $p = new TPDF('P', 'mm', 'A4'); $p->SetAutoPageBreak(false); $p->SetMargins(0, 0, 0);
    $__b = brand_use([]);
    $W = 85.6; $H = 54; $gap = 12; $x1 = (210 - 2 * $W - $gap) / 2; $x2 = $x1 + $W + $gap; $top = 18; $rowGap = 14; $perPage = 4;
    foreach (array_values($students) as $i => $s) {
        brand_course((int)($s['course_id'] ?? 0));
        if ($i % $perPage === 0) {
            $p->AddPage();
            $p->SetFont('Helvetica', '', 7); $p->SetTextColor(140); $p->SetXY(0, 7); $p->Cell(210, 4, pt('Student ID Cards (left: front, right: back)  - print at 100% / Actual size'), 0, 0, 'C');
            $p->SetXY(0, 289); $p->Cell(210, 4, POWERED_BY, 0, 0, 'C');
        }
        $y = $top + ($i % $perPage) * ($H + $rowGap);
        idcard_front($p, $s, $x1, $y); idcard_back($p, $s, $x2, $y);
        crop_marks($p, $x1, $y, $W, $H); crop_marks($p, $x2, $y, $W, $H);
    }
    brand_use($__b); return pdf_out($p, $file, $dest);
}


/** Student admission form (A4) */
function admission_pdf(array $s, string $dest = 'I') {
    $__b = brand_course((int)($s['course_id'] ?? 0)); $r = _admission_pdf($s, $dest); brand_use($__b); return $r;
}
function _admission_pdf(array $s, string $dest = 'I') {
    $f = fin((int)$s['id']); $inst = qa("SELECT * FROM fee_installments WHERE student_id=? ORDER BY due_date, seq", [(int)$s['id']]); $edu = edu_rows($s['education'] ?? null);
    [$NR, $NG, $NB] = NAVY; [$TR, $TG, $TB] = TEAL; $L = 12; $W = 186;
    $p = new TPDF('P', 'mm', 'A4'); $p->SetAutoPageBreak(false); $p->AddPage(); $p->SetTitle('Admission Form ' . $s['student_no']);
    $p->SetFillColor($NR, $NG, $NB); $p->Rect(0, 0, 210, 2.5, 'F');
    pdf_img_box($p, S('logo'), $L, 6, 24, 22);
    $p->SetTextColor($NR, $NG, $NB); $p->SetFont('Helvetica', 'B', 18); $p->SetXY($L + 26, 7); $p->FitCell($W - 52, 8, pt(S('site_name', 'Technical College')), 'C', 10);
    $p->SetTextColor(90); $p->SetFont('Helvetica', '', 9); $p->SetXY($L + 26, 16); $p->FitCell($W - 52, 4.5, pt(S('address')), 'C', 6);
    $p->SetXY($L + 26, 21); $p->FitCell($W - 52, 4.5, pt(trim(implode('   ', array_filter([S('phone') ? 'Ph: ' . S('phone') : '', S('email')])))), 'C', 6);
    $p->SetDrawColor($NR, $NG, $NB); $p->SetLineWidth(0.6); $p->Line($L, 31, $L + $W, 31); $p->SetLineWidth(0.2);
    $p->SetFillColor($NR, $NG, $NB); $p->RoundedRect($L, 34, 74, 8, 1.5, 'F'); $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 11); $p->SetXY($L, 34); $p->Cell(74, 8, 'STUDENT ADMISSION FORM', 0, 0, 'C');
    $p->SetTextColor(90); $p->SetFont('Helvetica', '', 8); $p->SetXY($L + $W - 60, 33.5); $p->Cell(60, 4, 'Student ID', 0, 2, 'R'); $p->SetTextColor($NR, $NG, $NB); $p->SetFont('Helvetica', 'B', 12); $p->Cell(60, 5, pt($s['student_no']), 0, 0, 'R');
    $sec = function (float $y, string $t, float $w = 186) use ($p, $L, $TR, $TG, $TB) { $p->SetFillColor($TR, $TG, $TB); $p->Rect($L, $y, $w, 6, 'F'); $p->SetTextColor(255); $p->SetFont('Helvetica', 'B', 8.5); $p->SetXY($L + 2, $y); $p->Cell($w - 4, 6, strtoupper($t)); return $y + 6; };
    $kv = function (float $y, array $rows, float $w) use ($p, $L) {     // 2 pairs per row
        $cw = $w / 2; $lw = $cw * 0.42; $p->SetDrawColor(217, 225, 232);
        foreach (array_chunk($rows, 2) as $pair) { $x = $L;
            foreach ($pair as [$k, $v]) { $p->SetFillColor(245, 248, 250); $p->SetXY($x, $y); $p->SetFont('Helvetica', '', 7.8); $p->SetTextColor(95); $p->Cell($lw, 6.5, pt($k), 1, 0, 'L', true);
                $p->SetFont('Helvetica', 'B', 8.6); $p->SetTextColor(25); $p->Cell($cw - $lw, 6.5, '', 1); $p->SetXY($x + $lw + 1, $y); $p->FitCell($cw - $lw - 2, 6.5, pt($v !== null && $v !== '' ? $v : '-'), 'L', 5.5); $x += $cw; }
            $y += 6.5; }
        return $y; };
    // personal + photo
    $y = $sec(46, 'Personal information', 148);
    $y = $kv($y, [['Student name', $s['name']], ["Father's name", $s['father_name']], ['CNIC / B-Form', $s['cnic']], ['Gender', $s['gender']], ['Date of birth', $s['dob'] ? dfmt($s['dob']) : ''], ['Phone', $s['phone']], ['Email', $s['email']], ['Address', $s['address']]], 148);
    $p->SetFillColor($NR, $NG, $NB); $p->Rect($L + 152, 46, 34, 42, 'F'); $p->SetFillColor(242, 245, 248); $p->Rect($L + 152.6, 46.6, 32.8, 40.8, 'F');
    if (!pdf_img_box($p, $s['photo'], $L + 152.6, 46.6, 32.8, 40.8, 'cover')) { $p->SetTextColor(160); $p->SetFont('Helvetica', '', 8); $p->SetXY($L + 152, 64); $p->Cell(34, 4, 'Paste photo', 0, 0, 'C'); }
    // course
    $y = $sec(max($y, 88) + 4, 'Course information');
    $y = $kv($y, [['Course', $s['course_name']], ['Duration', $s['duration'] ?? ''], ['Batch', $s['batch_name']], ['Shift', $s['shift_name']], ['Admission date', dfmt($s['admission_date'])], ['Status', ucfirst($s['status'])], ['ID card valid upto', $s['valid_upto'] ? dfmt($s['valid_upto'], 'M Y') : ''], ['Portal username', $s['username'] ?? '']], $W);
    // generic grid
    $grid = function (float $y, array $heads, array $ws, array $rows, array $right = []) use ($p, $L, $NR, $NG, $NB) {
        $p->SetFillColor(238, 243, 247); $p->SetDrawColor(217, 225, 232); $p->SetTextColor($NR, $NG, $NB); $p->SetFont('Helvetica', 'B', 7.8); $p->SetXY($L, $y);
        foreach ($heads as $i => $h) $p->Cell($ws[$i], 6, pt($h), 1, 0, in_array($i, $right) ? 'R' : 'L', true); $y += 6;
        $p->SetTextColor(30); $p->SetFont('Helvetica', '', 8.3);
        foreach ($rows as $r) { $p->SetXY($L, $y); foreach (array_values($r) as $i => $c) { $x = $p->GetX(); $p->Cell($ws[$i], 6, '', 1); $p->SetXY($x + 1, $y); $p->FitCell($ws[$i] - 2, 6, pt((string)$c), in_array($i, $right) ? 'R' : 'L', 5); $p->SetXY($x + $ws[$i], $y); } $y += 6; }
        return $y; };
    $y = $sec($y + 4, 'Education');
    $rows = []; foreach ($edu as $r) $rows[] = [$r['level'], $r['board'], $r['subject'], $r['year'], $r['roll'], $r['obtained'] . ($r['total'] !== '' ? ' / ' . $r['total'] : ''), $r['percent'] !== null ? $r['percent'] . '%' : '', $r['grade']];
    if (!$rows) $rows = [['Matric / SSC', '', '', '', '', '', '', ''], ['Intermediate / HSSC', '', '', '', '', '', '', '']];
    $y = $grid($y, ['Exam', 'Board / University', 'Group', 'Year', 'Roll no', 'Marks', '%', 'Grade'], [36, 40, 26, 14, 20, 22, 12, 16], $rows, [5, 6]);
    // fee
    $y = $sec($y + 4, 'Fee plan');
    $rows = []; foreach (array_slice($inst, 0, 8) as $i) $rows[] = [$i['seq'], $i['label'], dfmt($i['due_date']), money($i['amount']), money($i['paid']), ucfirst($i['status'])];
    if (count($inst) > 8) $rows[] = ['', '+ ' . (count($inst) - 8) . ' more installments', '', '', '', ''];
    $y = $grid($y, ['#', 'Installment', 'Due date', 'Amount', 'Paid', 'Status'], [10, 56, 34, 32, 32, 22], $rows ?: [['', 'No fee plan', '', '', '', '']], [3, 4]);
    $y += 3; $bw = $W / 5;
    foreach ([['Total fee', cur() . ' ' . money($s['total_fee'])], ['Discount', money($s['discount'])], ['Net fee', money($f['fee'])], ['Paid', money($f['paid'])], ['Remaining', money($f['remaining'])]] as $i => [$k, $v]) {
        $x = $L + $i * $bw; $p->SetDrawColor(217, 225, 232); $p->RoundedRect($x + 0.5, $y, $bw - 1, 12, 1.5, 'D');
        $p->SetXY($x + 2, $y + 1); $p->SetFont('Helvetica', '', 7.5); $p->SetTextColor(110); $p->Cell($bw - 4, 4, $k);
        $p->SetXY($x + 2, $y + 5.5); $p->SetFont('Helvetica', 'B', 10.5); $i === 4 && $f['remaining'] > 0 ? $p->SetTextColor(192, 57, 43) : $p->SetTextColor($NR, $NG, $NB); $p->FitCell($bw - 4, 5, pt($v), 'L', 6); }
    $y += 16;
    $p->SetDrawColor(200, 210, 220); $p->SetDash(1, 1); $p->Rect($L, $y, $W, 12); $p->SetDash();
    $p->SetXY($L + 2, $y + 1.5); $p->SetTextColor(60); $p->SetFont('Helvetica', '', 8);
    $p->MultiCell($W - 4, 4, pt('Declaration: I confirm that the information given above is correct. I will follow the rules of the institute and pay my fee installments on time. Fees once paid are non-refundable.'));
    $sy = max($y + 30, 270); $p->SetDrawColor(90);
    foreach (['Student signature', 'Father / Guardian signature', 'Principal / Admission officer'] as $i => $t) { $x = $L + $i * 64; $p->Line($x, $sy, $x + 58, $sy); $p->SetXY($x, $sy + 0.5); $p->SetFont('Helvetica', '', 7.5); $p->SetTextColor(90); $p->Cell(58, 4, $t, 0, 0, 'C'); }
    $p->SetFillColor($NR, $NG, $NB); $p->Rect(0, 289, 210, 8, 'F'); $p->SetTextColor(255); $p->SetFont('Helvetica', '', 8); $p->SetXY(0, 289); $p->Cell(210, 8, POWERED_BY, 0, 0, 'C');
    return pdf_out($p, 'admission-' . $s['student_no'] . '.pdf', $dest);
}
