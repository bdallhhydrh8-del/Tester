<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Http\Requests\Tester\ProblemRequest;
use App\Models\{Card, Issue, Project, ProjectAccess, TaskResponse, User};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * 3 projects, 12 testers each, 3 tasks per project, a note on almost every answer.
 * Safe to run again: a project whose name already exists is skipped.
 *
 *   php artisan db:seed --class=ManualSummaryDataSeeder
 */
class ManualSummaryDataSeeder extends Seeder
{
    private const TESTERS = 12;

    public function run(): void
    {
        if (! DB::table('tester_counter')->exists()) {
            DB::table('tester_counter')->insert(['last_number' => 0]);
        }

        $admin = User::whereIn('role', [Role::SuperAdmin->value, Role::Admin->value])->orderBy('id')->first()
            ?? User::create([
                'role' => Role::Admin, 'status' => 'active', 'name' => 'Seed Admin',
                'username' => 'seed-admin', 'password' => 'change-me-now',
            ]);

        $invitationId = DB::table('invitations')->insertGetId([
            'name' => 'Manual seed link', 'token' => Str::random(40),
            'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($this->projects() as $def) {
            if (Project::where('name', $def['name'])->exists()) {
                $this->command?->warn("Skipped {$def['name']} (already exists)");
                continue;
            }

            $project = Project::create([
                'name' => $def['name'], 'type' => $def['type'], 'link' => 'https://example.com',
                'note' => 'بيانات تجريبية', 'status' => 'live', 'created_by' => $admin->id,
            ]);

            DB::table('invitation_project')->insertOrIgnore([
                'invitation_id' => $invitationId, 'project_id' => $project->id,
            ]);

            $cards = collect($def['tasks'])->values()->map(fn ($title, $i) => Card::create([
                'project_id' => $project->id, 'position' => $i + 1,
                'title' => $title, 'instructions' => $title,
                'ask_success' => true, 'ask_ease' => true, 'ask_notes' => true,
                'ask_file' => false, 'required' => true,
            ]));

            $notes = $def['notes'];
            $reasons = ProblemRequest::REASONS;
            $k = 0;

            foreach (range(1, self::TESTERS) as $n) {
                $tester = $this->tester($n);

                DB::table('invitation_testers')->insertOrIgnore([
                    'invitation_id' => $invitationId, 'tester_id' => $tester->id, 'joined_at' => now(),
                ]);

                $access = ProjectAccess::create([
                    'tester_id' => $tester->id, 'project_id' => $project->id,
                    'invitation_id' => $invitationId,
                    'status' => 'finished',
                    'started_at' => now()->subDays(rand(1, 5)),
                    'finished_at' => now()->subHours(rand(1, 20)),
                    'device_type' => $n % 3 === 0 ? 'desktop' : 'phone',
                    'browser' => $n % 3 === 0 ? 'Chrome' : 'Safari',
                    'os' => $n % 3 === 0 ? 'Windows' : ($n % 2 ? 'Android' : 'iOS'),
                ]);

                foreach ($cards as $card) {
                    $failed = ($n + $card->position) % 7 === 0;   // roughly 1 in 7 answers fails

                    $response = TaskResponse::create([
                        'project_access_id' => $access->id, 'card_id' => $card->id,
                        'card_snapshot' => $card->only(['title', 'instructions', 'position', 'required']),
                        'duration_seconds' => rand(25, 240),
                        'success' => ! $failed,
                        'ease' => $failed ? null : rand(2, 5),
                        'notes' => $failed ? null : $notes[$k++ % count($notes)],
                        'submitted_at' => now(),
                    ]);

                    if ($failed) {
                        $reason = $reasons[$k++ % count($reasons)];

                        Issue::firstOrCreate(
                            ['project_access_id' => $access->id, 'card_id' => $card->id],
                            [
                                'project_id' => $project->id, 'tester_id' => $tester->id,
                                'reason' => $reason,
                                'description' => $reason === 'other' ? 'الصفحة تتجمد بعد الضغط على الزر' : null,
                                'status' => Issue::OPEN,
                            ],
                        );
                    }
                }
            }

            $this->command?->info("Created {$def['name']} (id {$project->id})");
        }
    }

    private function projects(): array
    {
        return [
            [
                'name' => 'تطبيق متجر الإلكترونيات',
                'type' => 'app',
                'tasks' => ['إنشاء حساب وتسجيل الدخول', 'البحث عن منتج وإضافته إلى السلة', 'إتمام عملية الدفع'],
                'notes' => [
                    'تسجيل الدخول بطيء جدا ويستغرق أكثر من عشر ثوان',
                    'رسالة الخطأ عند كلمة المرور الخاطئة غير واضحة',
                    'البحث سريع والنتائج دقيقة وأعجبني ذلك',
                    'زر إضافة إلى السلة صغير ويصعب الضغط عليه في الهاتف',
                    'لم أجد خيار الفلترة حسب السعر بسهولة',
                    'التصميم جميل والألوان مريحة للعين',
                    'صفحة الدفع طويلة وتحتاج إلى خطوات أقل',
                    'التطبيق أغلق فجأة مرة واحدة أثناء الدفع',
                    'لم أفهم الفرق بين الشحن العادي والسريع',
                    'تأكيد الطلب ظهر بسرعة وكان واضحا',
                    'الصور تحمل ببطء عند البحث',
                    'النصوص العربية أحيانا تظهر مقطوعة في الأزرار',
                    'أريد خيار الدفع عند الاستلام',
                    'السلة تفقد المنتجات بعد إغلاق التطبيق',
                    'تسجيل الحساب سهل ولم يأخذ وقتا',
                    'رمز التحقق وصل متأخرا',
                    'القائمة السفلية واضحة وسهلة الاستخدام',
                    'الخط صغير في صفحة تفاصيل المنتج',
                ],
            ],
            [
                'name' => 'موقع حجز المواعيد الطبية',
                'type' => 'website',
                'tasks' => ['البحث عن طبيب حسب التخصص', 'حجز موعد جديد', 'تعديل الموعد أو إلغاؤه'],
                'notes' => [
                    'البحث حسب التخصص سهل لكن القائمة طويلة',
                    'التقويم لا يوضح الأوقات المتاحة بشكل جيد',
                    'عملية الحجز سريعة ومن دون تعقيد',
                    'لم أجد زر تعديل الموعد إلا بعد بحث طويل',
                    'الموقع يعمل ببطء على اتصال الجوال',
                    'رسالة التأكيد جميلة لكنها لم تصلني على الهاتف',
                    'أحتاج إلى معرفة سعر الكشف قبل الحجز',
                    'الصفحة لا تتكيف جيدا مع شاشة الهاتف الصغيرة',
                    'ألغيت الموعد بسهولة وظهرت رسالة واضحة',
                    'اختيار الطبيب يحتاج إلى صور وتقييمات أكثر',
                    'حقل رقم الهاتف لا يقبل الأرقام العربية',
                    'التنقل بين الصفحات سلس وواضح',
                    'زر الحجز يختفي تحت لوحة المفاتيح',
                    'ألوان الموقع هادئة ومناسبة لموقع طبي',
                    'لم يتضح لي أن الحجز تم فعلا إلا بعد تحديث الصفحة',
                    'الفلاتر تعيد ضبط نفسها عند الرجوع للخلف',
                ],
            ],
            [
                'name' => 'تطبيق توصيل الطعام',
                'type' => 'app',
                'tasks' => ['اختيار مطعم وإضافة وجبة', 'تحديد عنوان التوصيل', 'متابعة الطلب بعد تأكيده'],
                'notes' => [
                    'قائمة المطاعم جذابة وسهلة التصفح',
                    'تحديد الموقع على الخريطة لم يعمل من أول مرة',
                    'تتبع الطلب مفيد لكن التحديث بطيء',
                    'الأسعار لا تظهر بوضوح قبل فتح الوجبة',
                    'أضفت وجبة بالخطأ ولم أجد طريقة سريعة لحذفها',
                    'التطبيق يستهلك البطارية بسرعة',
                    'خيار تعديل العنوان مخفي ولم أفهم مكانه',
                    'الإشعارات وصلت في وقتها وكانت واضحة',
                    'صفحة الوجبة تحتاج إلى وصف للمكونات',
                    'اللغة العربية جيدة لكن بعض الأزرار بالإنجليزية',
                    'الدفع الإلكتروني فشل مرتين قبل أن ينجح',
                    'أحببت إمكانية إعادة طلب وجبة سابقة',
                    'الخريطة تتحرك ببطء على هاتفي',
                    'لم أستطع التواصل مع السائق من داخل التطبيق',
                    'التصميم عصري لكن بعض الأيقونات غير مفهومة',
                    'وقت التوصيل المتوقع لم يكن دقيقا',
                    'عملية التسجيل طويلة قليلا',
                ],
            ],
        ];
    }

    private function tester(int $n): User
    {
        $phone = sprintf('+9677700%05d', $n);

        return User::where('phone', $phone)->first() ?? User::create([
            'role' => Role::Tester, 'status' => 'active', 'name' => "Seed Tester $n",
            'phone' => $phone, 'tester_number' => $this->nextTesterNumber(),
        ]);
    }

    private function nextTesterNumber(): int
    {
        return DB::transaction(function () {
            $next = DB::table('tester_counter')->lockForUpdate()->value('last_number') + 1;
            DB::table('tester_counter')->update(['last_number' => $next]);

            return $next;
        });
    }
}