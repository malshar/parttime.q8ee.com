<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ChecklistItem;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\Language;

class ChecklistDocument
{
    public function __construct(private ApplicationWorkflow $workflow) {}

    public function build(Application $application, User $checker): string
    {
        Settings::setOutputEscapingEnabled(true);

        $i = $application->instructor;
        $degree = $i->highestDegreeRow();
        $checklist = $this->workflow->checklist($application);

        $word = new PhpWord;
        $word->setDefaultFontName('Arial');
        $word->setDefaultFontSize(11);
        $word->getSettings()->setThemeFontLang(new Language(null, null, 'ar-KW'));
        $section = $word->addSection(['marginTop' => Converter::cmToTwip(2), 'marginBottom' => Converter::cmToTwip(2)]);
        $rtl = ['bidi' => true, 'alignment' => Jc::START];
        $bold = ['bold' => true];

        $logo = public_path('img/paaet-logo.png');
        if (is_file($logo)) {
            $section->addImage($logo, ['width' => 60, 'alignment' => Jc::END]);
        }
        $section->addText('التاريخ : '.now()->format('Y/m/d'), [], $rtl);
        $section->addText('Check List', ['bold' => true, 'size' => 16], ['alignment' => Jc::CENTER]);
        $section->addText('ما يخص المستعان به للتدريس بكليات الهيئة', ['bold' => true, 'underline' => 'single', 'size' => 13], ['bidi' => true, 'alignment' => Jc::CENTER]);
        $section->addTextBreak();

        $rows = [
            ['الاسم الثلاثي للمستعان به (المنتدب)', $i->full_name],
            ['الرقم المدني', $i->civil_id, 'تاريخ انتهاء البطاقة المدنية', $i->civil_id_expires_on->format('Y/m/d')],
            ['المؤهل العلمي', $degree?->title ?? '—', 'تاريخ الحصول على المؤهل', $degree ? $degree->obtained_on->format('Y/m/d') : '—'],
            ['جهة العمل', $i->employer, 'المسمى الوظيفي', $i->job_title],
            ['الكلية المنتدب إليها', __('app.college_name', [], 'ar'), 'القسم العلمي', __('app.dept_name', [], 'ar')],
            ['الفصل الدراسي', __('app.terms.types.'.$application->term->type, [], 'ar'), 'العام الدراسي', $application->term->academic_year],
        ];
        foreach ($rows as $r) {
            $line = $r[0].' : '.$r[1].(isset($r[2]) ? '        '.$r[2].' : '.$r[3] : '');
            $section->addText($line, [], $rtl);
        }
        $section->addTextBreak();
        $section->addText('❖ قائمة المستندات المطلوبة :', $bold + ['underline' => 'single'], $rtl);

        // Fix 2: a line whose only mapped items carry condition `assigned` (currently only line 1,
        // the timetable) is pending until sections are assigned, not "not applicable" — printed ☐,
        // same as the department lines, instead of "—"/"لا ينطبق".
        $itemsByLine = ChecklistItem::query()->where('condition', '!=', 'never')->get()->groupBy('official_line');

        // Spec §5: the 12 official lines are fixed text, independent of how many per-degree items
        // map to a line (several levels can share line 5/6). Lines 2/3 are department-issued and
        // always print ☐; every other line looks at the applicant's applicable checklist rows for
        // that line (none applicable → "لا ينطبق"; all satisfied → ☑; otherwise ☐).
        foreach (ChecklistItem::OFFICIAL_LINES as $line => $info) {
            if (in_array($line, [2, 3], true)) {
                $mark = '☐';
            } else {
                $rows = array_filter($checklist, fn ($row) => $row['item']->official_line === $line);
                if ($rows === []) {
                    $lineItems = $itemsByLine->get($line, collect());
                    $pending = $lineItems->isNotEmpty() && $lineItems->every(fn ($i) => $i->condition === 'assigned');
                    $mark = $pending ? '☐' : '—';
                } else {
                    $satisfied = true;
                    foreach ($rows as $row) {
                        if (! in_array($row['state'], ApplicationWorkflow::SATISFIED_STATES, true)) {
                            $satisfied = false;
                            break;
                        }
                    }
                    $mark = $satisfied ? '☑' : '☐';
                }
            }
            $label = $info['label'].($info['note'] ? ' ( '.$info['note'].' )' : '');
            if ($mark === '—') {
                $label .= ' — لا ينطبق';
            }
            $run = $section->addTextRun($rtl + ['indentation' => ['left' => Converter::cmToTwip(0.5)]]);
            $run->addText($mark, ['name' => 'Arial Unicode MS']);
            $run->addText(' '.$label.' .');
        }

        $section->addTextBreak();
        $section->addText('❖ تم التدقيق بواسطة :', $bold, $rtl);
        $section->addText('الاسم : '.$checker->name, [], $rtl);

        Storage::disk('local')->makeDirectory('generated');
        $path = Storage::disk('local')->path('generated/checklist-'.$application->id.'-'.Str::random(12).'.docx');
        IOFactory::createWriter($word, 'Word2007')->save($path);

        return $path;
    }
}
