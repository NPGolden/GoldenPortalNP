<?php
/**
 * Accounting reports — the common A4 landscape page (GAS-CP-R97-342).
 * The layout of the customer's statement of account (R97-340) as a small class, so that the supplier statement and the report of
 * open amounts look the same: title left, logo right, gold rule; navy table heading repeated on every page; «brought forward» /
 * «carried forward»; footer and «Page n of m» on every page. Loaded on demand (require_once) — not an API module.
 */
declare(strict_types=1);
require_once __DIR__ . '/pdf.php';

final class AccReport {
    public const NAVY = '#0B1E2D'; public const GOLD = '#C89B3C'; public const INK = '#1F2933'; public const LINE = '#C8CED6'; public const HEAD = '#EEF2F6'; public const RED = '#9B2C2C'; public const GREEN = '#2E7D32'; public const MUTE = '#6a7179'; public const AMBER = '#8a6d0f';
    public PdfWriter $pdf; public float $y = 0.0; public float $L = 12.0; public float $R = 285.0; public float $W = 273.0; public float $BOT = 195.0;
    /** @var callable|null set while a table is open: called with false before the page ends and with true on the new page */
    public $onBreak = null;
    private bool $started = false;
    public function __construct(private string $title, private string $sub, private string $docNo, private int $pages, private array $bd) { $this->pdf = new PdfWriter(true); $this->page(); }
    private function page(): void {
        $p = $this->pdf; if ($this->started) $p->addPage(); $this->started = true;
        if (!empty($this->bd['logo'])) $p->image($this->bd['logo'], $this->R - 45, 9, 45, 16);
        $p->setColor(self::NAVY); $p->setFont('B', 15); $p->text($this->L, 17, mb_strtoupper($this->title));
        $p->setFont('R', 8.5); $p->setColor(self::GOLD); $p->text($this->L, 23, $this->sub);
        $p->setLineWidth(0.6); $p->line($this->L, 27, $this->R, 27); $this->y = 32;
        $p->setColor(self::GOLD); $p->setLineWidth(0.3); $p->line($this->L, 199, $this->R, 199);      // the footer is drawn when the page opens, so the last page has it too
        $p->setFont('R', 7); $p->setColor(self::MUTE); $p->text($this->L, 203, (($this->bd['footer'] ?? '') ?: ($this->bd['name'] ?? '')) . ' · ' . $this->docNo);
        $p->text($this->R, 203, $this->pages ? t('soa.page', ['n' => $p->pageNo(), 'm' => $this->pages]) : (string)$p->pageNo(), 'R');
    }
    public function need(float $hh): void { if ($this->y + $hh > $this->BOT - ($this->onBreak ? 7 : 0)) { if ($this->onBreak) ($this->onBreak)(false); $this->page(); if ($this->onBreak) ($this->onBreak)(true); } }
    /** Table heading: navy band, white capitals; a long heading is set smaller, never over its neighbour. $cols = [label, width mm, align]. */
    public function band(array $cols): void {
        $p = $this->pdf; $p->setColor(self::NAVY); $p->rect($this->L, $this->y, array_sum(array_column($cols, 1)), 6.2, 'F'); $p->setColor('#FFFFFF'); $x = $this->L;
        foreach ($cols as [$lab, $cw, $al]) { $u = mb_strtoupper($lab); $fs = 7.0; while ($fs > 5.4 && $p->width($u, 'B', $fs) > $cw - 3) $fs -= 0.2; $p->setFont('B', $fs); $p->text($x + 1.5, $this->y + 4.3, $u, $al, $cw - 3); $x += $cw; }
        $this->y += 6.2;
    }
    public function cx(array $cols): array { $o = []; $x = $this->L; foreach ($cols as $c) { $o[] = $x; $x += $c[1]; } return $o; }
    public function h1(string $s, string $right = ''): void {
        $p = $this->pdf; $this->y += 3; $this->need(24); $p->setColor(self::NAVY); $p->setFont('B', 10.5); $p->text($this->L, $this->y + 4.5, $s);
        if ($right !== '') { $p->setFont('R', 7.5); $p->setColor(self::MUTE); $p->text($this->R, $this->y + 4.5, $right, 'R'); }
        $p->setColor(self::GOLD); $p->setLineWidth(0.4); $p->line($this->L, $this->y + 6.5, $this->R, $this->y + 6.5); $this->y += 10;
    }
    /** A line of sums under the columns given: $vals = [column index => text]. Strong = shaded band (totals, carried forward). */
    public function sums(array $cols, string $label, array $vals, bool $strong): void {
        $p = $this->pdf; $cx = $this->cx($cols);
        if ($strong) { $p->setColor(self::HEAD); $p->rect($this->L, $this->y, $this->W, 6, 'F'); }
        $p->setFont($strong ? 'B' : 'R', 7.4); $p->setColor($strong ? self::NAVY : self::MUTE); $p->text($this->L + 1.5, $this->y + 4.1, $label);
        $p->setColor(self::NAVY); $p->setFont('B', 7.4); foreach ($vals as $i => $val) $p->text($cx[$i] + 1.5, $this->y + 4.1, (string)$val, 'R', $cols[$i][1] - 3);
        if (!$strong) { $p->setColor(self::GOLD); $p->setLineWidth(0.3); $p->line($this->L, $this->y + 6, $this->L + $this->W, $this->y + 6); }
        $this->y += 6.4;
    }
    public function groupBand(string $s, string $right = ''): void { $p = $this->pdf; $p->setColor(self::HEAD); $p->rect($this->L, $this->y, $this->W, 5.6, 'F'); $p->setColor(self::NAVY); $p->setLineWidth(0.35); $p->line($this->L, $this->y, $this->L + $this->W, $this->y); $p->setFont('B', 7.6); $p->text($this->L + 1.5, $this->y + 3.9, $s); if ($right !== '') { $p->setFont('R', 7.2); $p->text($this->R - 1.5, $this->y + 3.9, $right, 'R'); } $this->y += 5.8; }
    public function rule(): void { $this->pdf->setColor(self::LINE); $this->pdf->setLineWidth(0.2); $this->pdf->line($this->L, $this->y + 0.5, $this->R, $this->y + 0.5); $this->y += 1.2; }
    public function pageCount(): int { return $this->pdf->pageNo(); }
    public function bytes(): string { return $this->pdf->bytes($this->docNo); }
}
