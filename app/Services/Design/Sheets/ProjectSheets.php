<?php

declare(strict_types=1);

namespace App\Services\Design\Sheets;

use App\Enums\DeviceKind;
use App\Models\DesignDevice;
use App\Models\DesignFloor;
use App\Models\DesignProject;
use App\Services\Design\Calculation\DesignCalculator;
use App\Services\Design\Calculation\GroupColors;
use App\Services\Design\Calculation\GroupResult;
use App\Services\Design\Calculation\ProjectCalculation;
use App\Services\Design\PlanImageException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;

/**
 * Листы проекта ЭОМ в PDF (А3 альбомный, рамка и основная надпись по ГОСТ Р 21.101-2020,
 * форма 3): общие данные, расчёт нагрузок, однолинейная схема щита, планы этажей с трассами,
 * спецификация. Всё считается из расстановки — как на странице проекта.
 */
class ProjectSheets
{
    private const float W = 420.0;

    private const float H = 297.0;

    private const string FONT = 'osifont';

    private const string CSS = '
        body, td, th, p, h3 { font-family: osifont; }
        h3 { font-size: 13pt; font-weight: normal; margin: 0 0 2mm 0; }
        table { border-collapse: collapse; width: 100%; font-size: 9pt; }
        td, th { border: 0.25mm solid #000; padding: 0.8mm 1.2mm; vertical-align: top; }
        th { font-weight: normal; text-align: center; }
        td.c { text-align: center; }
        p { font-size: 9pt; margin: 0 0 1.5mm 0; }
        .m { font-size: 8pt; color: #333; }
    ';

    public function __construct(
        private readonly DesignCalculator $calculator,
        private readonly PlanImageRenderer $plans,
        private readonly GroupColors $colors,
        private readonly GostSymbols $symbols,
        private readonly Config $config,
    ) {}

    /**
     * PDF целиком, байты. Расчёт с проблемами (нет щита, нет масштаба) — исключение с причиной.
     */
    public function pdf(DesignProject $project): string
    {
        $project->loadMissing('floors.devices');
        $calc = $this->calculator->calculate($project);
        if ($calc->hasProblems()) {
            throw new PlanImageException('Листы не собрать: '.implode(' ', $calc->problems));
        }

        // Сначала планы освещения всех этажей, потом розеточной и силовой сети — как в ручном проекте.
        $planSheets = [];
        foreach (PlanSheetKind::cases() as $kind) {
            foreach ($project->floors as $floor) {
                $own = $floor->devices->filter(fn (DesignDevice $device): bool => $kind->shows($device->kind) && ! in_array($device->kind, [DeviceKind::Panel, DeviceKind::Riser, DeviceKind::JunctionBox], true));
                if ($own->isNotEmpty()) {
                    $planSheets[] = [$floor, $kind];
                }
            }
        }
        $titles = ['Общие данные', 'Расчёт электрических нагрузок', 'Однолинейная схема щита ЩР-1'];
        foreach ($planSheets as [$floor, $kind]) {
            $titles[] = $kind->title($floor->name);
        }
        $titles[] = 'Спецификация оборудования, изделий и материалов';

        $pdf = $this->document();
        $code = 'ЭОМ-'.$project->id;
        $sheet = 0;
        $total = count($titles);
        $tempFiles = [];
        try {
            $this->page($pdf, $project, $code, ++$sheet, $total, $titles[0]);
            $this->general($pdf, $project, $calc, $titles, $code);

            $this->page($pdf, $project, $code, ++$sheet, $total, $titles[1]);
            $this->loads($pdf, $calc);

            $this->page($pdf, $project, $code, ++$sheet, $total, $titles[2]);
            $tempFiles[] = $svg = $this->schemeSvg($calc);
            $pdf->Image($svg, 25, 12, 385, 0, 'svg');

            foreach ($planSheets as [$floor, $kind]) {
                $this->page($pdf, $project, $code, ++$sheet, $total, $kind->title($floor->name));
                $tempFiles[] = $image = $this->plans->render($floor, $calc, $kind);
                $tempFiles = [...$tempFiles, ...$this->plan($pdf, $floor, $calc, $image, $kind)];
            }

            $this->page($pdf, $project, $code, ++$sheet, $total, 'Спецификация');
            $this->specification($pdf, $calc);

            return $pdf->Output('', 'S');
        } finally {
            foreach ($tempFiles as $file) {
                @unlink($file);
            }
        }
    }

    private function document(): Mpdf
    {
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];
        $tempDir = storage_path('app/mpdf');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A3-L',
            'tempDir' => $tempDir,
            'fontDir' => [...$fontDirs, resource_path('fonts')],
            'fontdata' => $fontData + [self::FONT => ['R' => 'osifont.ttf']],
            'default_font' => self::FONT,
            'margin_left' => 0,
            'margin_right' => 0,
            'margin_top' => 0,
            'margin_bottom' => 0,
            'margin_header' => 0,
            'margin_footer' => 0,
            'autoPageBreak' => false,
            // Знаков, которых нет в шрифте ГОСТ (Δ, φ, ≈), берём из стандартных шрифтов.
            'useSubstitutions' => true,
        ]);
        $pdf->SetTitle('Проект ЭОМ');
        $pdf->SetAutoPageBreak(false);
        // Стили таблиц — один раз на документ: внутри WriteFixedPosHTML тег <style> печатается текстом.
        $pdf->WriteHTML(self::CSS, HTMLParserMode::HEADER_CSS);

        return $pdf;
    }

    /** Новый лист: рамка, поле подшивки и основная надпись. */
    private function page(Mpdf $pdf, DesignProject $project, string $code, int $sheet, int $total, string $title): void
    {
        $pdf->AddPage('L');
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->SetLineWidth(0.7);
        $pdf->Rect(20, 5, self::W - 25, self::H - 10);
        $this->text($pdf, self::W - 25, self::H - 1.6, 'Формат А3', 7, 'R');

        // Основная надпись, форма 3: 185 × 55 мм в правом нижнем углу.
        $x0 = self::W - 5 - 185;
        $y0 = self::H - 5 - 55;
        $pdf->Rect($x0, $y0, 185, 55);
        $pdf->SetLineWidth(0.3);
        $xx = $x0;
        foreach ([10, 10, 10, 10, 15, 10] as $w) {
            $xx += $w;
            // В строках подписей графы «Кол.уч.» и «№ док.» объединены с соседними.
            $bottom = in_array(round($xx - $x0), [10.0, 30.0], true) ? $y0 + 25 : $y0 + 55;
            $pdf->Line($xx, $y0, $xx, $bottom);
        }
        for ($k = 1; $k <= 10; $k++) {
            $pdf->SetLineWidth($k === 5 ? 0.6 : 0.25);
            $pdf->Line($x0, $y0 + 5 * $k, $x0 + 65, $y0 + 5 * $k);
        }
        foreach ([0 => 'Изм.', 10 => 'Кол.уч.', 20 => 'Лист', 30 => '№ док.', 40 => 'Подп.', 55 => 'Дата'] as $dx => $label) {
            $this->text($pdf, $x0 + $dx + 0.8, $y0 + 23.8, $label, 6.3);
        }
        $engineer = (string) $this->config->get('design.engineer', '');
        foreach (['Разраб.', 'Пров.', '', '', 'Н. контр.', 'ГИП'] as $k => $role) {
            $this->text($pdf, $x0 + 0.8, $y0 + 28.8 + 5 * $k, $role, 6.3);
        }
        $this->text($pdf, $x0 + 20.8, $y0 + 28.8, $engineer, 6.3);

        $xr = $x0 + 65;
        $pdf->SetLineWidth(0.6);
        $pdf->Line($xr, $y0 + 10, $x0 + 185, $y0 + 10);
        $pdf->Line($xr, $y0 + 25, $x0 + 185, $y0 + 25);
        $pdf->Line($xr, $y0 + 40, $x0 + 185, $y0 + 40);
        $pdf->Line($xr + 70, $y0 + 25, $xr + 70, $y0 + 55);
        $pdf->SetLineWidth(0.3);
        $pdf->Line($xr + 70, $y0 + 30, $x0 + 185, $y0 + 30);
        $pdf->Line($xr + 85, $y0 + 25, $xr + 85, $y0 + 40);
        $pdf->Line($xr + 100, $y0 + 25, $xr + 100, $y0 + 40);

        $this->text($pdf, $xr + 60, $y0 + 7.5, $code, 13, 'C');
        $object = trim($project->name.($project->customer ? ' ('.$project->customer.')' : ''));
        $this->fitText($pdf, $xr + 60, $y0 + 18.5, $object, 8, 116);
        $this->fitText($pdf, $xr + 35, $y0 + 33.5, 'Электроснабжение и электроосвещение', 7.5, 66);
        $this->text($pdf, $xr + 77.5, $y0 + 28.8, 'Стадия', 6.5, 'C');
        $this->text($pdf, $xr + 92.5, $y0 + 28.8, 'Лист', 6.5, 'C');
        $this->text($pdf, $xr + 110, $y0 + 28.8, 'Листов', 6.5, 'C');
        $this->text($pdf, $xr + 77.5, $y0 + 36.5, 'Р', 10, 'C');
        $this->text($pdf, $xr + 92.5, $y0 + 36.5, (string) $sheet, 10, 'C');
        $this->text($pdf, $xr + 110, $y0 + 36.5, (string) $total, 10, 'C');
        $this->fitText($pdf, $xr + 35, $y0 + 48.5, $title, 8, 64);
        // Графа организации: от xr+70 до правого края (50 мм), центр — xr+95.
        $this->fitText($pdf, $xr + 95, $y0 + 48.5, (string) $this->config->get('design.organization', ''), 9, 46);
    }

    /**
     * @param  list<string>  $titles
     */
    private function general(Mpdf $pdf, DesignProject $project, ProjectCalculation $calc, array $titles, string $code): void
    {
        $sheets = '';
        foreach ($titles as $i => $title) {
            $sheets .= '<tr><td class="c">'.($i + 1).'</td><td>'.e($title).'</td><td></td></tr>';
        }
        $installed = 0.0;
        foreach ($calc->groups as $group) {
            $installed += $group->powerKw;
        }
        $rows = [
            ['Объект', e($project->object_type->label().': '.$project->name)],
            ['Вид работ', e($project->mounting->label())],
            ['Ввод', e($project->phases->label())],
            ['Разрешённая мощность', $this->num($calc->allowedKw, 1).' кВт'],
            ['Установленная мощность (по группам)', $this->num($installed, 2).' кВт'],
            ['Расчётная мощность', $this->num($calc->designKw, 1).' кВт, cos φ '.$this->num($calc->designCos, 2).' — '.e($calc->designNorm)],
            ['Расчётный ток на вводе', $this->num($calc->designCurrentA, 1).' А'],
            ['Вводной аппарат и кабель', e($calc->inputBreaker.', '.$calc->inputCable)],
            ['Потеря напряжения на вводе', $this->num($calc->inputDropPercent, 2).' %'],
            ['Щит', 'ЩР-1 на '.$calc->panelSizeLabel],
            ['Категория надёжности электроснабжения', 'III'],
        ];
        $main = '';
        foreach ($rows as [$name, $value]) {
            $main .= '<tr><td>'.$name.'</td><td>'.$value.'</td></tr>';
        }
        $notes = [
            'Проект выполнен по СП 256.1325800.2016 и ПУЭ (7-е изд.). Система заземления — TN-C-S, ГЗШ — в щите ЩР-1.',
            'Групповые линии — кабелем ВВГнг(А)-LS. Линии освещения защищены автоматическими выключателями, розеточные и силовые — дифавтоматами с током утечки 30 мА (ПУЭ 7.1.79).',
            'Потеря напряжения от ввода до конца группы — не более 3 % для освещения и 4 % для прочих линий (СП 256, п. 8.23).',
            $project->mounting->label().'.',
            'Трассы на планах показаны условно (по кратчайшему пути под прямыми углами); уточняются при монтаже.',
            'Светильники — по выбору заказчика, в спецификацию не входят. Высоты установки розеток и выключателей — по согласованию с заказчиком.',
            'Документ выпущен автоматически по расстановке оборудования и подлежит проверке и подписи ответственного инженера.',
        ];
        $notesHtml = '';
        foreach ($notes as $i => $note) {
            $notesHtml .= '<p>'.($i + 1).'. '.e($note).'</p>';
        }

        $this->html($pdf, 25, 12, 180, 200, '<h3>Ведомость листов основного комплекта '.e($code).'</h3>
            <table><tr><th style="width:15mm">Лист</th><th>Наименование</th><th style="width:30mm">Примечание</th></tr>'.$sheets.'</table>');
        $this->html($pdf, 215, 12, 190, 120, '<h3>Основные показатели</h3><table>'.$main.'</table>');
        $this->html($pdf, 25, 140, 200, 95, '<h3>Общие указания</h3>'.$notesHtml);
    }

    private function loads(Mpdf $pdf, ProjectCalculation $calc): void
    {
        $rows = '';
        foreach ($calc->groups as $group) {
            $rows .= '<tr><td class="c">'.$group->number.'</td><td>'.e($group->title).'<br><span class="m">'.e($this->devices($group)).'</span></td>'
                .'<td class="c">'.$this->num($group->powerKw, 2).'</td><td class="c">'.$this->num($group->currentA, 1).'</td>'
                .'<td>'.e($group->breaker).'</td><td>'.e($group->cable).'</td><td class="c">'.$this->num($group->lengthM, 1).'</td>'
                .'<td class="c">'.$this->num($group->totalDropPercent, 2).'</td><td class="c">'.e((string) $group->phase).'</td></tr>';
        }
        $this->html($pdf, 25, 12, 385, 220, '<h3>Расчёт групповых линий щита ЩР-1</h3>
            <table><tr><th style="width:12mm">Гр.</th><th>Что питает</th><th style="width:18mm">P, кВт</th><th style="width:16mm">I, А</th>
            <th style="width:50mm">Аппарат</th><th style="width:42mm">Кабель</th><th style="width:16mm">L, м</th><th style="width:20mm">ΔU, %</th><th style="width:14mm">Фаза</th></tr>'
            .$rows.'</table>
            <p class="m">ΔU — потеря напряжения от ввода до конца группы, с учётом ввода. Мощность розеточной группы — 0,4 кВт на розетку, не больше 2 кВт; одна розетка в группе — 2,2 кВт; светильник — 60 Вт (допущения, видны в проекте).</p>');
    }

    /** Однолинейная схема: ввод, шина, отходящие группы с аппаратами и таблица под ними. */
    private function schemeSvg(ProjectCalculation $calc): string
    {
        $groups = $calc->groups;
        $n = max(1, count($groups));
        $col = min(24.0, 330.0 / $n);
        $x0 = 55.0;
        $bus = 45.0;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="385mm" height="210mm" viewBox="0 0 385 210" font-family="osifont">';
        $svg .= '<text x="0" y="6" font-size="5">Однолинейная схема щита ЩР-1</text>';
        // Ввод.
        $svg .= '<line x1="10" y1="12" x2="10" y2="'.$bus.'" stroke="#000" stroke-width="0.5"/>';
        $svg .= '<rect x="6" y="22" width="8" height="12" fill="none" stroke="#000" stroke-width="0.4"/>';
        $svg .= '<text x="16" y="27" font-size="3">QF0 '.$this->x($calc->inputBreaker).'</text>';
        $svg .= '<text x="16" y="32" font-size="2.6">'.$this->x($calc->inputCable).', от ЩУ</text>';
        $svg .= '<line x1="10" y1="'.$bus.'" x2="'.($x0 + $col * $n).'" y2="'.$bus.'" stroke="#000" stroke-width="1"/>';

        $labels = ['Группа', 'Аппарат', 'Кабель', 'L, м', 'P, кВт', 'I, А', 'ΔU, %', 'Фаза', 'Назначение'];
        $tableTop = 110.0;
        foreach ($labels as $i => $label) {
            $svg .= '<text x="10" y="'.($tableTop + 4 + $i * 7).'" font-size="2.8">'.$label.'</text>';
            $svg .= '<line x1="8" y1="'.($tableTop + $i * 7).'" x2="'.($x0 + $col * $n).'" y2="'.($tableTop + $i * 7).'" stroke="#000" stroke-width="0.2"/>';
        }
        $bottom = $tableTop + count($labels) * 7 + 30;
        $svg .= '<line x1="8" y1="'.$bottom.'" x2="'.($x0 + $col * $n).'" y2="'.$bottom.'" stroke="#000" stroke-width="0.2"/>';

        foreach ($groups as $i => $group) {
            $x = $x0 + $col * $i + $col / 2;
            $color = $this->colors->route($group);
            $svg .= '<line x1="'.$x.'" y1="'.$bus.'" x2="'.$x.'" y2="'.$tableTop.'" stroke="'.$color.'" stroke-width="0.6"/>';
            $svg .= '<rect x="'.($x - 3).'" y="58" width="6" height="12" fill="#fff" stroke="#000" stroke-width="0.4"/>';
            if ($group->kind->needsRcd()) {
                $svg .= '<circle cx="'.$x.'" cy="78" r="3" fill="#fff" stroke="#000" stroke-width="0.4"/>';
            }
            $svg .= '<text x="'.($x + 3.5).'" y="66" font-size="2.4">QF'.$group->number.'</text>';
            // Длинные надписи — в две строки: «АВДТ C16» / «1P+N 30 мА», «ВВГнг(А)-LS» / «3×2,5».
            $values = ['гр.'.$group->number, $this->twoLines($group->breaker), $this->twoLines($group->cable), $this->num($group->lengthM, 1), $this->num($group->powerKw, 2),
                $this->num($group->currentA, 1), $this->num($group->totalDropPercent, 2), (string) $group->phase];
            foreach ($values as $k => $value) {
                $lines = explode("\n", $value);
                foreach ($lines as $j => $line) {
                    $y = $tableTop + (count($lines) > 1 ? 3 + 3 * $j : 4.5) + $k * 7;
                    $svg .= '<text x="'.($x - $col / 2 + 1).'" y="'.$y.'" font-size="2.3">'.$this->x($line).'</text>';
                }
            }
            // Назначение — повёрнутым текстом в последней строке.
            $svg .= '<text transform="translate('.($x + 1).','.($bottom - 1).') rotate(-90)" font-size="2.2">'.$this->x(mb_substr($group->title, 0, 40)).'</text>';
            $svg .= '<line x1="'.($x0 + $col * $i).'" y1="'.$tableTop.'" x2="'.($x0 + $col * $i).'" y2="'.$bottom.'" stroke="#000" stroke-width="0.2"/>';
        }
        $svg .= '<line x1="'.($x0 + $col * $n).'" y1="'.$tableTop.'" x2="'.($x0 + $col * $n).'" y2="'.$bottom.'" stroke="#000" stroke-width="0.2"/>';
        $svg .= '<line x1="8" y1="'.$tableTop.'" x2="8" y2="'.$bottom.'" stroke="#000" stroke-width="0.2"/>';
        $svg .= '<text x="10" y="'.($bottom + 6).'" font-size="2.6">Прямоугольник — автоматический выключатель, с кружком — дифавтомат 30 мА. Щит ЩР-1 на '.$calc->panelSizeLabel.', ГЗШ и шины N, PE — в щите.</text>';
        $svg .= '</svg>';
        $svg = $this->gost($svg);

        $path = sys_get_temp_dir().'/sheet-scheme-'.bin2hex(random_bytes(6)).'.svg';
        file_put_contents($path, $svg);

        return $path;
    }

    /**
     * @return list<string> временные файлы значков
     */
    private function plan(Mpdf $pdf, DesignFloor $floor, ProjectCalculation $calc, string $image, PlanSheetKind $sheet): array
    {
        $size = getimagesize($image);
        $iw = $size === false ? 1 : max(1, $size[0]);
        $ih = $size === false ? 1 : max(1, $size[1]);
        // Поле под план: слева 285 × 222 мм, справа — условные обозначения.
        $scale = min(285 / $iw, 222 / $ih);
        $pdf->Image($image, 25, 10, $iw * $scale, $ih * $scale, 'png');

        $kinds = [];
        foreach ($floor->devices as $device) {
            if ($sheet->shows($device->kind)) {
                $kinds[$device->kind->value] = $device->kind;
            }
        }
        $icons = [];
        $legend = '';
        foreach ($kinds as $kind) {
            $icons[] = $icon = $this->symbols->icon($kind);
            $legend .= '<tr><td class="c" style="width:22mm"><img src="'.e($icon).'" style="width:18mm;height:9mm"></td><td>'.e($kind->label()).'</td></tr>';
        }
        $groups = '';
        foreach ($calc->groups as $group) {
            if (isset($group->routes[$floor->id]) && $sheet->showsGroup($group)) {
                $groups .= '<tr><td class="c" style="width:22mm;color:'.$this->colors->route($group).'">гр.'.$group->number.'</td><td>'.e($group->breaker).', '.e($group->cable).'</td></tr>';
            }
        }
        $this->html($pdf, 315, 12, 95, 220, '<h3>'.e($sheet->title($floor->name)).'</h3><p class="m">Условные обозначения (ГОСТ 21.210-2014)</p><table>'.$legend.'</table>'
            .'<p class="m">Группы: освещение — красные линии, розетки и силовые — синие</p><table>'.$groups.'</table>'
            .'<p class="m">Трассы показаны условно, по кратчайшему пути под прямыми углами; уточняются при монтаже.</p>');

        return $icons;
    }

    private function specification(Mpdf $pdf, ProjectCalculation $calc): void
    {
        $rows = '';
        foreach ($calc->materials as $i => $line) {
            $rows .= '<tr><td class="c">'.($i + 1).'</td><td>'.e($line->name).'</td><td class="c">'.e($line->unit).'</td><td class="c">'.$this->num($line->quantity(), 0).'</td><td></td></tr>';
        }
        $this->html($pdf, 25, 12, 385, 220, '<h3>Спецификация оборудования, изделий и материалов</h3>
            <table><tr><th style="width:14mm">Поз.</th><th>Наименование и техническая характеристика</th><th style="width:20mm">Ед.</th><th style="width:22mm">Кол.</th><th style="width:60mm">Примечание</th></tr>'
            .$rows.'<tr><td></td><td>Светильники</td><td></td><td></td><td>по выбору заказчика</td></tr></table>');
    }

    private function html(Mpdf $pdf, float $x, float $y, float $w, float $h, string $body): void
    {
        $pdf->WriteFixedPosHTML($this->gost($body), $x, $y, $w, $h, 'auto');
    }

    private function text(Mpdf $pdf, float $x, float $y, string $text, float $size, string $align = 'L'): void
    {
        $text = $this->gost($text);
        $pdf->SetFont(self::FONT, '', $size);
        $width = $pdf->GetStringWidth($text);
        $left = match ($align) {
            'C' => $x - $width / 2,
            'R' => $x - $width,
            default => $x,
        };
        $pdf->Text($left, $y, $text);
    }

    /** Текст по центру, уменьшается до ширины поля. */
    private function fitText(Mpdf $pdf, float $x, float $y, string $text, float $size, float $maxWidth): void
    {
        $pdf->SetFont(self::FONT, '', $size);
        while ($size > 4 && $pdf->GetStringWidth($text) > $maxWidth) {
            $size -= 0.5;
            $pdf->SetFont(self::FONT, '', $size);
        }
        $this->text($pdf, $x, $y, $text, $size, 'C');
    }

    /** Делит надпись на две строки по пробелу ближе к середине. */
    private function twoLines(string $text): string
    {
        if (mb_strlen($text) <= 10) {
            return $text;
        }
        $middle = intdiv(mb_strlen($text), 2);
        $best = null;
        foreach (array_keys(mb_str_split($text)) as $i) {
            if (mb_substr($text, $i, 1) === ' ' && ($best === null || abs($i - $middle) < abs($best - $middle))) {
                $best = $i;
            }
        }
        if ($best === null) {
            return $text;
        }

        return mb_substr($text, 0, $best)."\n".mb_substr($text, $best + 1);
    }

    /** В шрифте ГОСТ нет «ё» — на чертежах пишут «е». */
    private function gost(string $text): string
    {
        return str_replace(['ё', 'Ё'], ['е', 'Е'], $text);
    }

    private function devices(GroupResult $group): string
    {
        $parts = [];
        foreach ($group->devices as $label => $count) {
            $parts[] = $label.' — '.$count;
        }

        return implode(', ', $parts);
    }

    private function num(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', ' ');
    }

    private function x(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Имя файла: проект и дата выпуска. */
    public function fileName(DesignProject $project): string
    {
        $safe = preg_replace('/[^\p{L}\p{N}]+/u', '_', $project->name) ?? 'проект';

        return 'Проект_ЭОМ_'.trim($safe, '_').'_'.Carbon::now()->format('Y-m-d').'.pdf';
    }
}
