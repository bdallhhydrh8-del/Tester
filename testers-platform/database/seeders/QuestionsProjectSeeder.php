<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\{Card, Project, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 *   php artisan db:seed --class=QuestionsProjectSeeder
 * Safe to run again: a project whose name already exists is skipped.
 */
class QuestionsProjectSeeder extends Seeder
{
    public function run(): void
    {
        $name = 'تطبيق الخدمات المصرفية';

        if (Project::where('name', $name)->exists()) {
            $this->command?->warn("Skipped {$name} (already exists)");
            return;
        }

        $admin = User::whereIn('role', [Role::SuperAdmin->value, Role::Admin->value])
            ->orderBy('id')->firstOrFail();

        $project = Project::create([
            'name' => $name,
            'type' => 'app',
            'link' => 'https://example.com/bank-app',
            'note' => 'نفّذ المهام بالترتيب، وأجب عن الأسئلة بعد كل مهمة.',
            'status' => 'live',
            'created_by' => $admin->id,
        ]);

        $cards = [
            [
                'title' => 'فتح حساب جديد',
                'instructions' => 'حمّل التطبيق وأنشئ حسابًا جديدًا حتى تصل إلى الشاشة الرئيسية.',
                'ask_ease' => true, 'ask_notes' => true, 'ask_file' => false, 'required' => true,
                'custom_questions' => [
                    [
                        'id' => 'q1', 'type' => 'radio', 'display' => 'list',
                        'label' => 'هل كانت خطوات التسجيل واضحة؟',
                        'options' => ['واضحة جدا', 'واضحة إلى حد ما', 'غير واضحة'],
                    ],
                ],
            ],
            [
                'title' => 'تحويل مبلغ إلى حساب آخر',
                'instructions' => 'حوّل مبلغًا تجريبيًا إلى حساب آخر وتأكد من وصول رسالة التأكيد.',
                'ask_ease' => true, 'ask_notes' => true, 'ask_file' => true, 'required' => true,
                'custom_questions' => [
                    [
                        'id' => 'q1', 'type' => 'radio', 'display' => 'scale',
                        'label' => 'ما مدى ثقتك بأن التحويل تم بشكل صحيح؟',
                        'options' => ['1', '2', '3', '4', '5'],
                        'scale_labels' => ['غير واثق', 'واثق جدا'],
                    ],
                    [
                        'id' => 'q2', 'type' => 'checkbox', 'display' => 'list',
                        'label' => 'ما المشاكل التي واجهتها؟',
                        'options' => ['بطء', 'رسالة خطأ غير واضحة', 'أزرار صغيرة', 'لا شيء'],
                    ],
                ],
            ],
            [
                'title' => 'عرض كشف الحساب',
                'instructions' => 'افتح كشف الحساب وابحث عن آخر عملية تحويل قمت بها.',
                'ask_ease' => true, 'ask_notes' => false, 'ask_file' => false, 'required' => true,
                'custom_questions' => [
                    [
                        'id' => 'q1', 'type' => 'checkbox', 'display' => 'list',
                        'label' => 'ما الذي استخدمته للوصول إلى العملية؟',
                        'options' => ['البحث', 'التصفية حسب التاريخ', 'التمرير في القائمة'],
                    ],
                ],
            ],
            [
                'title' => 'تغيير كلمة المرور',
                'instructions' => 'غيّر كلمة المرور من صفحة الإعدادات. هذه المهمة اختيارية.',
                'ask_ease' => true, 'ask_notes' => true, 'ask_file' => false, 'required' => false,
                'custom_questions' => [
                    [
                        'id' => 'q1', 'type' => 'radio', 'display' => 'list',
                        'label' => 'هل وجدت خيار تغيير كلمة المرور بسهولة؟',
                        'options' => ['نعم', 'بعد بحث', 'لم أجده'],
                    ],
                ],
            ],
        ];

        foreach ($cards as $i => $card) {
            Card::create([...$card, 'project_id' => $project->id, 'position' => $i + 1]);
        }

        // Grant it through the seed link from ManualSummaryDataSeeder, if that link exists
        $link = DB::table('invitations')->where('name', 'Manual seed link')->value('id');
        if ($link) {
            DB::table('invitation_project')->insertOrIgnore([
                'invitation_id' => $link, 'project_id' => $project->id,
            ]);
        }

        $this->command?->info("Created {$name} (id {$project->id}) with " . count($cards) . ' cards');
    }
}