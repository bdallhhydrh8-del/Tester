<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\{Card, Project, Setting, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 *   php artisan db:seed --class=ExtraProjectsSeeder
 * Replaces the default task form with 8 default cards, and creates 3 projects.
 * A project whose name already exists is skipped, so it is safe to run again.
 */
class ExtraProjectsSeeder extends Seeder
{
    private const S5 = ['1', '2', '3', '4', '5'];

    public function run(): void
    {
        $admin = User::whereIn('role', [Role::SuperAdmin->value, Role::Admin->value])
            ->orderBy('id')->firstOrFail();

        $default = $this->defaultCards();
        $custom = $this->customCards();

        // The default task form that new projects start from
        Setting::current()->update(['default_cards' => $default]);

        $projects = [
            ['name' => 'منصة التعلم الإلكتروني', 'type' => 'website', 'cards' => $default],
            ['name' => 'تطبيق حجز الفنادق', 'type' => 'app', 'cards' => $custom],
            ['name' => 'متجر الأجهزة المنزلية', 'type' => 'website',
                'cards' => [...array_slice($default, 0, 4), ...array_slice($custom, 3, 4)]],
        ];

        $link = DB::table('invitations')->where('name', 'Manual seed link')->value('id');

        foreach ($projects as $def) {
            if (Project::where('name', $def['name'])->exists()) {
                $this->command?->warn("Skipped {$def['name']} (already exists)");
                continue;
            }

            $project = Project::create([
                'name' => $def['name'], 'type' => $def['type'], 'link' => 'https://example.com',
                'note' => 'نفّذ المهام بالترتيب، وأجب عن الأسئلة بعد كل مهمة.',
                'status' => 'live', 'created_by' => $admin->id,
            ]);

            foreach ($def['cards'] as $i => $card) {
                Card::create([...$card, 'project_id' => $project->id, 'position' => $i + 1]);
            }

            if ($link) {
                DB::table('invitation_project')->insertOrIgnore([
                    'invitation_id' => $link, 'project_id' => $project->id,
                ]);
            }

            $this->command?->info("Created {$def['name']} (id {$project->id}) with " . count($def['cards']) . ' cards');
        }
    }

    private function card(string $title, string $instructions, ?array $questions = null,
                          bool $file = false, bool $required = true): array
    {
        return [
            'title' => $title, 'instructions' => $instructions,
            'ask_ease' => true, 'ask_notes' => true, 'ask_file' => $file,
            'required' => $required, 'custom_questions' => $questions,
        ];
    }

    private function q(string $id, string $type, string $label, array $options, ?array $scale = null): array
    {
        return array_filter([
            'id' => $id, 'type' => $type, 'display' => $scale ? 'scale' : 'list',
            'label' => $label, 'options' => $options, 'scale_labels' => $scale,
        ], fn ($v) => $v !== null);
    }

    /** 8 default cards: built-in questions only */
    private function defaultCards(): array
    {
        return [
            $this->card('فتح الصفحة الرئيسية', 'افتح الموقع أو التطبيق وتصفح الصفحة الرئيسية.'),
            $this->card('إنشاء حساب', 'أنشئ حسابًا جديدًا حتى تصل إلى الصفحة الرئيسية.'),
            $this->card('تسجيل الدخول', 'سجّل الخروج ثم سجّل الدخول مرة أخرى بالحساب نفسه.'),
            $this->card('البحث', 'ابحث عن عنصر محدد وافتح أول نتيجة.'),
            $this->card('فتح صفحة التفاصيل', 'افتح صفحة تفاصيل أي عنصر وراجع المعلومات المعروضة.', null, true),
            $this->card('إضافة إلى المفضلة', 'أضف عنصرًا إلى المفضلة ثم افتح قائمة المفضلة.'),
            $this->card('تعديل الملف الشخصي', 'غيّر اسمك أو صورتك من صفحة الملف الشخصي.', null, true),
            $this->card('تسجيل الخروج', 'سجّل الخروج من الحساب. هذه المهمة اختيارية.', null, false, false),
        ];
    }

    /** 8 custom cards: 3 or 4 custom questions each */
    private function customCards(): array
    {
        $q = fn (...$a) => $this->q(...$a);

        return [
            $this->card('التسجيل وتسجيل الدخول', 'أنشئ حسابًا ثم سجّل الدخول به.', [
                $q('q1', 'radio', 'كم استغرق إنشاء الحساب برأيك؟', ['أقل من دقيقة', 'من دقيقة إلى ثلاث', 'أكثر من ثلاث دقائق']),
                $q('q2', 'radio', 'ما مدى وضوح رسائل الخطأ؟', self::S5, ['غير واضحة', 'واضحة جدا']),
                $q('q3', 'checkbox', 'ما الحقول التي وجدتها مزعجة؟', ['الاسم', 'رقم الهاتف', 'كلمة المرور', 'لا شيء']),
            ]),
            $this->card('البحث عن منتج أو خدمة', 'ابحث عن عنصر محدد باستخدام أدوات البحث المتاحة.', [
                $q('q1', 'radio', 'كيف وجدت نتائج البحث؟', ['دقيقة', 'مقبولة', 'بعيدة عما أريد']),
                $q('q2', 'checkbox', 'ما الأدوات التي استخدمتها؟', ['شريط البحث', 'التصنيفات', 'الفلاتر', 'الترتيب']),
                $q('q3', 'radio', 'ما مدى سرعة ظهور النتائج؟', self::S5, ['بطيئة', 'سريعة جدا']),
            ]),
            $this->card('تصفح صفحة التفاصيل', 'افتح صفحة تفاصيل عنصر وراجع كل ما فيها.', [
                $q('q1', 'radio', 'هل وجدت المعلومات التي تحتاجها؟', ['نعم كاملة', 'جزء منها', 'لا']),
                $q('q2', 'checkbox', 'ما العناصر التي لفتت انتباهك؟', ['الصور', 'السعر', 'التقييمات', 'الوصف']),
                $q('q3', 'radio', 'ما مدى وضوح الصور والنصوص؟', self::S5, ['غير واضحة', 'واضحة جدا']),
                $q('q4', 'radio', 'هل كان الزر الرئيسي واضحًا؟', ['نعم', 'إلى حد ما', 'لا']),
            ], true),
            $this->card('إضافة إلى السلة أو الحجز', 'أضف عنصرًا إلى السلة أو ابدأ عملية حجز.', [
                $q('q1', 'radio', 'هل كان واضحًا أن العنصر أُضيف؟', ['نعم', 'إلى حد ما', 'لا']),
                $q('q2', 'checkbox', 'ما الخيارات التي ظهرت لك؟', ['الكمية', 'اللون أو الحجم', 'التاريخ', 'لم تظهر خيارات']),
                $q('q3', 'radio', 'ما مدى سهولة تعديل الاختيار؟', self::S5, ['صعبة', 'سهلة جدا']),
            ]),
            $this->card('إتمام الدفع', 'أكمل عملية الدفع التجريبية حتى شاشة التأكيد.', [
                $q('q1', 'radio', 'ما رأيك في عدد خطوات الدفع؟', ['قليلة', 'مناسبة', 'كثيرة']),
                $q('q2', 'checkbox', 'ما طرق الدفع التي ظهرت لك؟', ['بطاقة بنكية', 'محفظة إلكترونية', 'الدفع عند الاستلام']),
                $q('q3', 'radio', 'ما مدى ثقتك بأن عملية الدفع آمنة؟', self::S5, ['غير واثق', 'واثق جدا']),
                $q('q4', 'radio', 'هل وصلتك رسالة تأكيد؟', ['نعم', 'تأخرت', 'لم تصل']),
            ], true),
            $this->card('تتبع الطلب أو الحجز', 'افتح صفحة طلباتك أو حجوزاتك وتحقق من حالة آخر عملية.', [
                $q('q1', 'radio', 'هل وجدت الصفحة بسهولة؟', ['نعم', 'بعد بحث', 'لم أجدها']),
                $q('q2', 'checkbox', 'ما المعلومات التي ظهرت لك؟', ['الحالة', 'التاريخ', 'السعر', 'تفاصيل العنصر']),
                $q('q3', 'radio', 'ما مدى وضوح حالة الطلب؟', self::S5, ['غير واضحة', 'واضحة جدا']),
            ]),
            $this->card('الإعدادات والإشعارات', 'افتح الإعدادات وغيّر خيارات الإشعارات واللغة.', [
                $q('q1', 'radio', 'هل وجدت صفحة الإعدادات بسهولة؟', ['نعم', 'بعد بحث', 'لم أجدها']),
                $q('q2', 'checkbox', 'ما الخيارات التي غيّرتها؟', ['الإشعارات', 'اللغة', 'كلمة المرور', 'لم أغيّر شيئًا']),
                $q('q3', 'radio', 'ما مدى وضوح أسماء الخيارات؟', self::S5, ['غير واضحة', 'واضحة جدا']),
                $q('q4', 'radio', 'هل ظهر تأكيد بعد حفظ التغيير؟', ['نعم', 'لا', 'لا أذكر']),
            ], false, false),
            $this->card('التواصل مع الدعم', 'ابحث عن طريقة للتواصل مع الدعم أو إرسال استفسار.', [
                $q('q1', 'radio', 'هل وجدت وسيلة للتواصل مع الدعم؟', ['نعم بسهولة', 'بصعوبة', 'لم أجد']),
                $q('q2', 'checkbox', 'ما الوسائل التي وجدتها؟', ['نموذج مراسلة', 'واتساب', 'هاتف', 'أسئلة شائعة']),
                $q('q3', 'radio', 'ما مدى فائدة صفحة الأسئلة الشائعة؟', self::S5, ['غير مفيدة', 'مفيدة جدا']),
            ], false, false),
        ];
    }
}