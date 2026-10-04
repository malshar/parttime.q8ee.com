<?php

namespace Database\Seeders;

use App\Models\ChecklistItem;
use Illuminate\Database\Seeder;

class ChecklistItemSeeder extends Seeder
{
    public function run(): void
    {
        // [code, label, note, provided_by, condition, renews_each_term, stage, exemptable, official_line] (spec §3.2)
        $items = [
            ['assignment_letter', 'كشف التكليف للمنتدب', null, 'department', 'always', false, 0, false, 2],
            ['attestation', 'كشف المزاولة للمنتدب', null, 'department', 'always', false, 0, false, 3],
            ['civil_id', 'صورة البطاقة المدنية سارية المفعول', null, 'applicant', 'always', false, 1, false, 4],
            ['cv', 'السيرة الذاتية', null, 'applicant', 'always', false, 1, false, null],
            ['degree_bachelor', 'صورة شهادة البكالوريوس', null, 'applicant', 'always', false, 1, false, 5],
            ['degree_master', 'صورة شهادة الماجستير', null, 'applicant', 'holds_master', false, 1, false, 5],
            ['degree_phd', 'صورة شهادة الدكتوراه', null, 'applicant', 'holds_phd', false, 1, false, 5],
            ['transcript_bachelor', 'كشف درجات البكالوريوس', null, 'applicant', 'always', false, 1, true, null],
            ['transcript_master', 'كشف درجات الماجستير', null, 'applicant', 'holds_master', false, 1, true, null],
            ['transcript_phd', 'كشف درجات الدكتوراه', null, 'applicant', 'holds_phd', false, 1, true, null],
            ['equivalency_bachelor', 'معادلة شهادة البكالوريوس', 'للمؤهلات الصادرة من خارج دولة الكويت', 'applicant', 'foreign_bachelor', false, 1, false, 6],
            ['equivalency_master', 'معادلة شهادة الماجستير', 'للمؤهلات الصادرة من خارج دولة الكويت', 'applicant', 'foreign_master', false, 1, false, 6],
            ['equivalency_phd', 'معادلة شهادة الدكتوراه', 'للمؤهلات الصادرة من خارج دولة الكويت', 'applicant', 'foreign_phd', false, 1, false, 6],
            ['social_insurance', 'شهادة من المؤسسة العامة للتأمينات الاجتماعية', 'للعاملين في القطاع الخاص فقط', 'applicant', 'private_sector', true, 2, false, 7],
            ['experience', 'صورة من شهادة الخبرة', 'لحملة شهادة البكالوريوس، لا تقل عن 10 سنوات', 'applicant', 'bachelor_only', false, 1, false, 8],
            ['salary_cert', 'شهادة راتب حديثة', null, 'applicant', 'always', true, 2, false, 9],
            ['iban', 'كشف الآيبان IBAN معتمد من البنك', null, 'applicant', 'always', false, 2, false, 10],
            ['employer_approval', 'موافقة جهة العمل', 'موجهة لمدير عام الهيئة ومدون بها الفصل الدراسي والعام الدراسي', 'applicant', 'never', true, 2, false, 11],
            ['undertaking', 'نموذج إقرار وتعهد', 'صورة ملونة من نموذج الكلية موقعة من المنتدب', 'applicant', 'always', true, 2, false, 12],
            ['timetable', 'الجدول الدراسي من نظام البانر', 'يرفعه المنتدب من نظام البانر بعد إسناد الشعب', 'applicant', 'assigned', true, 2, false, 1],
            ['schedule', 'الجدول الدراسي', null, 'department', 'never', false, 0, false, null],
        ];

        foreach ($items as $i => [$code, $label, $note, $by, $cond, $renews, $stage, $exemptable, $line]) {
            ChecklistItem::updateOrCreate(['code' => $code], [
                'label_ar' => $label, 'note_ar' => $note, 'sort_order' => $i + 1,
                'provided_by' => $by, 'condition' => $cond, 'renews_each_term' => $renews,
                'stage' => $stage, 'exemptable' => $exemptable, 'official_line' => $line,
                'optional' => false,   // 5b: optional rows are no longer seeded; the column stays for future use
            ]);
        }
    }
}
