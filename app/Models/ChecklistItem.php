<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChecklistItem extends Model
{
    public const CODES = ['assignment_letter', 'attestation', 'civil_id', 'cv',
        'degree_bachelor', 'degree_master', 'degree_phd',
        'transcript_bachelor', 'transcript_master', 'transcript_phd',
        'equivalency_bachelor', 'equivalency_master', 'equivalency_phd',
        'social_insurance', 'experience', 'salary_cert', 'iban',
        'employer_approval', 'undertaking', 'timetable', 'schedule'];

    public const STAGE_DEPARTMENT = 0;

    public const STAGE_COMMITTEE = 1;

    public const STAGE_AFTER_APPROVAL = 2;

    /**
     * Official Check List lines (spec §3.2/§5), 1..12: the fixed label/note printed by
     * ChecklistDocument regardless of how many per-degree items map to a line. Labels match the
     * official form (docs/forms/checklist.md). Notes are kept identical to what the printer
     * produced before this task for lines 4-12, which for lines 6 and 8 is the *seeded* item's
     * note_ar, not the official form's own note text: the official form's notes for those two
     * lines include a trailing "فقط" ("للمؤهلات الصادرة من خارج دولة الكويت فقط" and "لحملة شهادة
     * البكالوريوس فقط، لا تقل عن 10 سنوات") that the seeded wording below intentionally omits, to
     * keep the printed Check List unchanged for an application that was already printed before
     * this task.
     */
    public const OFFICIAL_LINES = [
        1 => ['label' => 'الجدول الدراسي', 'note' => null],
        2 => ['label' => 'كشف التكليف للمنتدب', 'note' => null],
        3 => ['label' => 'كشف المزاولة للمنتدب', 'note' => null],
        4 => ['label' => 'صورة البطاقة المدنية سارية المفعول', 'note' => null],
        5 => ['label' => 'صورة من المؤهل العلمي', 'note' => null],
        6 => ['label' => 'صورة من معادلة المؤهل العلمي', 'note' => 'للمؤهلات الصادرة من خارج دولة الكويت'],
        7 => ['label' => 'شهادة من المؤسسة العامة للتأمينات الاجتماعية', 'note' => 'للعاملين في القطاع الخاص فقط'],
        8 => ['label' => 'صورة من شهادة الخبرة', 'note' => 'لحملة شهادة البكالوريوس، لا تقل عن 10 سنوات'],
        9 => ['label' => 'شهادة راتب حديثة', 'note' => null],
        10 => ['label' => 'كشف الآيبان IBAN معتمد من البنك', 'note' => null],
        11 => ['label' => 'موافقة جهة العمل', 'note' => 'موجهة لمدير عام الهيئة ومدون بها الفصل الدراسي والعام الدراسي'],
        12 => ['label' => 'نموذج إقرار وتعهد', 'note' => 'موقع من قبل المنتدب'],
    ];

    /**
     * Profile fields each item certifies (spec §4.2 rule 4b): an earlier copy stops being on file once
     * any of these changed after it was accepted. Items not listed have no profile dependency. The
     * degree_<level>/equivalency_<level> keys are the flat audit-detail keys ProfileDiff emits for
     * that level's row (spec §3.1 rule 4b).
     */
    public const PROFILE_FIELDS = [
        'civil_id' => ['civil_id', 'civil_id_expires_on'],
        'degree_bachelor' => ['degree_bachelor_title', 'degree_bachelor_country', 'degree_bachelor_obtained_on'],
        'degree_master' => ['degree_master_title', 'degree_master_country', 'degree_master_obtained_on'],
        'degree_phd' => ['degree_phd_title', 'degree_phd_country', 'degree_phd_obtained_on'],
        'equivalency_bachelor' => ['degree_bachelor_title', 'degree_bachelor_country', 'degree_bachelor_obtained_on'],
        'equivalency_master' => ['degree_master_title', 'degree_master_country', 'degree_master_obtained_on'],
        'equivalency_phd' => ['degree_phd_title', 'degree_phd_country', 'degree_phd_obtained_on'],
        'experience' => ['experience_years', 'highest_degree'],
        'social_insurance' => ['employer', 'employer_sector'],
        'iban' => ['iban', 'bank_name', 'bank_branch'],
    ];

    protected $fillable = ['code', 'label_ar', 'note_ar', 'sort_order', 'provided_by', 'condition', 'optional',
        'renews_each_term', 'stage', 'exemptable', 'official_line'];

    protected function casts(): array
    {
        return ['renews_each_term' => 'boolean', 'optional' => 'boolean', 'exemptable' => 'boolean', 'official_line' => 'integer', 'stage' => 'integer'];
    }

    public function isDepartment(): bool
    {
        return $this->provided_by === 'department';
    }

    public function isStageTwo(): bool
    {
        return $this->stage === self::STAGE_AFTER_APPROVAL;
    }

    /** `condition = never` (spec §3.2/§4): retired, excluded from every plan collection and never blocks anything. */
    public function isRetired(): bool
    {
        return $this->condition === 'never';
    }

    public function appliesTo(Instructor $i, ?Application $a = null): bool
    {
        return match ($this->condition) {
            'always' => true,
            'private_sector' => $i->needsSocialInsuranceCertificate(),
            'bachelor_only' => $i->isBachelorOnly(),
            'master_or_above' => ! $i->isBachelorOnly(),
            'holds_master' => $i->holds('master'),
            'holds_phd' => $i->holds('phd'),
            'foreign_bachelor' => $i->holds('bachelor') && $i->isForeignDegree('bachelor'),
            'foreign_master' => $i->holds('master') && $i->isForeignDegree('master'),
            'foreign_phd' => $i->holds('phd') && $i->isForeignDegree('phd'),
            'assigned' => $a !== null && $a->assignments()->exists(),
            default => false, // 'never' (retired) and anything unknown
        };
    }
}
