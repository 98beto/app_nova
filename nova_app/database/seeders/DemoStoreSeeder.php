<?php

namespace Database\Seeders;

use App\Actions\CapturePayment;
use App\Enums\DeveloperPaymentStatus;
use App\Enums\EarningStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PromotionAudience;
use App\Enums\PromotionDiscountType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\Category;
use App\Models\DeveloperProfile;
use App\Models\Download;
use App\Models\Payment;
use App\Models\Promotion;
use App\Models\Review;
use App\Models\User;
use App\Services\DemoStoreMedia;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DemoStoreSeeder extends Seeder
{
    /** Demo credentials used in local/testing or when explicitly enabled. */
    public const string PASSWORD = 'AppNova-demo-2026!';

    /** @var list<string> */
    private const array GENDERS = ['female', 'male', 'female', 'male', 'non_binary', 'prefer_not_to_say'];

    /**
     * Adult birth dates so every demo user may install any catalogue app.
     *
     * @var list<string>
     */
    private const array BIRTH_DATES = ['2004-03-10', '1999-07-22', '1995-11-02', '1988-05-18', '1979-09-30', '2001-01-14', '1993-04-07', '1969-12-01'];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) && ! config('demo.seed', false)) {
            $this->command->warn('DemoStoreSeeder requires local/testing or SEED_DEMO_DATA=true.');

            return;
        }
        $this->call(CategorySeeder::class);
        $media = new DemoStoreMedia;
        $users = [];
        foreach (range(1, 15) as $number) {
            $user = $this->account("user{$number}", "Usuario Demo {$number}", UserRole::User);
            if ($this->eligible($user, UserRole::User)) {
                $users[$number] = $user;
            }
        }
        $companies = ['Brújula Digital', 'Semilla Creativa', 'Nube Clara', 'Faro Interactivo', 'Taller Horizonte'];
        $catalogue = [
            ['Lista Serena', 'productivity', 'Organiza tareas y recordatorios con listas sencillas para recuperar tiempo cada día.'],
            ['Huerto en Casa', 'education', 'Aprende a cultivar verduras en tu balcón con consejos de riego y un calendario de temporada.'],
            ['Rutas del Bosque', 'entertainment', 'Descubre paisajes y prepara tus paseos con una colección de rutas y notas de viaje.'],
            ['Ajedrez de Bolsillo', 'games', 'Practica aperturas y resuelve desafíos de ajedrez a tu ritmo.'],
            ['Agenda Compartida', 'productivity', 'Reúne tus citas y proyectos familiares en una agenda clara y fácil de consultar.'],
            ['Palabras Viajeras', 'education', 'Amplía tu vocabulario con ejercicios breves y expresiones útiles para viajar.'],
            ['Radio Horizonte', 'entertainment', 'Explora programas culturales y guarda tus episodios favoritos para escucharlos después.'],
            ['Conversor Claro', 'utilities', 'Convierte medidas de cocina, distancia y temperatura sin complicaciones.'],
            ['Notas de Aula', 'education', 'Prepara fichas de estudio y repasa conceptos con sesiones cortas de aprendizaje.'],
            ['Puzzle del Mar', 'games', 'Relájate completando rompecabezas inspirados en los colores del océano.'],
            ['Mi Despensa', 'utilities', 'Lleva el control de los alimentos y prepara una lista de compra para evitar desperdicios.'],
            ['Diario Creativo', 'productivity', 'Guarda ideas y pequeñas metas en un diario personal organizado por temas.'],
            ['Cielo Nocturno', 'education', 'Conoce las constelaciones y aprende a reconocer los planetas con guías ilustradas.'],
            ['Ritmo Urbano', 'entertainment', 'Descubre propuestas musicales y crea colecciones para cada momento del día.'],
            ['Sudoku del Día', 'games', 'Entrena la lógica con retos de distintos niveles y pistas para seguir aprendiendo.'],
            ['Tiempo de Enfoque', 'productivity', 'Alterna sesiones de concentración y descanso con un temporizador sin distracciones.'],
            ['Mapa de Recuerdos', 'entertainment', 'Organiza recuerdos de tus viajes y redacta historias sobre tus lugares preferidos.'],
            ['Linterna Amiga', 'utilities', 'Encuentra herramientas sencillas para iluminar y resolver pequeñas tareas cotidianas.'],
            ['Cocina de Barrio', 'education', 'Aprende recetas caseras y planifica menús variados con ingredientes de temporada.'],
            ['Islas de Ingenio', 'games', 'Explora una colección de acertijos y desafíos de estrategia para disfrutar sin prisas.'],
        ];
        foreach ($companies as $index => $company) {
            $number = $index + 1;
            $owner = $this->account("dev{$number}", "Desarrollador Demo {$number}", UserRole::Developer);
            if (! $this->eligible($owner, UserRole::Developer)) {
                continue;
            }
            $activated = $number <= 4;
            $developer = DeveloperProfile::query()->firstOrCreate(['user_id' => $owner->id], [
                'company_name' => $company,
                'payment_status' => $activated ? DeveloperPaymentStatus::Paid : DeveloperPaymentStatus::Pending,
                'activated_at' => $activated ? now()->subMonths(7) : null,
            ]);
            if ($activated && $developer->wasRecentlyCreated) {
                $this->completedPayment($owner, null, PaymentPurpose::DeveloperActivation, (string) config('services.paypal.developer_fee', '25.00'), "DEMO-ACTIVATION-{$owner->id}", now()->subMonths(7));
            }
            foreach (array_slice($catalogue, $index * 4, 4, true) as $appIndex => [$name, $categorySlug, $description]) {
                $slug = 'demo-'.Str::slug($name);
                if (Application::query()->where('slug', $slug)->exists()) {
                    continue;
                }
                $category = Category::query()->where('slug', $categorySlug)->where('is_active', true)->first();
                if ($category === null) {
                    continue;
                }
                $icon = $media->image("icon-{$number}", 'https://ui-avatars.com/api/?'.http_build_query([
                    'name' => $company, 'size' => 256, 'format' => 'png', 'background' => '4338ca', 'color' => 'ffffff',
                ]), true);
                $screenshots = [];
                foreach (range(1, 4) as $position) {
                    $screenshots[] = [
                        'position' => $position,
                        'image_path' => $media->image("screen-{$position}", "https://picsum.photos/seed/appnova-demo-{$position}/480/800.jpg"),
                    ];
                }
                DB::transaction(function () use ($slug, $name, $developer, $category, $description, $appIndex, $icon, $screenshots, $users, $index): void {
                    $application = Application::query()->create([
                        'slug' => $slug, 'name' => $name, 'developer_id' => $developer->id,
                        'category_id' => $category->id, 'description' => $description,
                        'minimum_age' => [0, 3, 7, 12, 16, 18][$appIndex % 6],
                        'price' => $appIndex % 4 === 3 ? '2.99' : '0.00', 'status' => 'approved',
                        'published_at' => now()->subDays(60 - $appIndex), 'icon_path' => $icon,
                    ]);
                    $application->screenshots()->createMany($screenshots);
                    if ((float) $application->price === 0.0) {
                        $this->activity($application, $users, $appIndex, $index < 4);
                    } else {
                        $this->purchases($application, $users, $appIndex);
                    }
                });
            }
        }
        $this->promotions($users);
        if ($media->usedFallback) {
            $this->command->warn('Demo media API unavailable or invalid; cached local PNG fallbacks used (no further requests this run).');
        }
        $this->command->info('Demo accounts: dev1..5@appnova.test / user1..15@appnova.test; password: '.self::PASSWORD);
    }

    /**
     * Two demo campaigns, created once by the first administrator (skipped when none exists yet).
     *
     * @param  array<int, User>  $users
     */
    private function promotions(array $users): void
    {
        $admin = User::query()->where('role', UserRole::Admin->value)->orderBy('id')->first();
        if ($admin === null) {
            return;
        }
        $campaigns = [
            ['code' => 'DEMO-SEMANA-PRODUCTIVA', 'name' => 'Semana Productiva', 'message' => '20% de descuento en todas las apps de pago.',
                'discount_type' => PromotionDiscountType::Percentage, 'discount_value' => '20.00', 'all_applications' => true,
                'audience' => PromotionAudience::Segment, 'audience_rules' => ['gender' => 'female', 'age_min' => null, 'age_max' => null, 'category_id' => null],
                'users' => array_filter($users, fn (User $user): bool => $user->gender === 'female'), 'applications' => []],
            ['code' => 'DEMO-REGALO-BIENVENIDA', 'name' => 'Regalo de bienvenida', 'message' => 'Islas de Ingenio gratis para nuevas cuentas.',
                'discount_type' => PromotionDiscountType::Percentage, 'discount_value' => '100.00', 'all_applications' => false,
                'audience' => PromotionAudience::Selected, 'audience_rules' => ['count' => count(array_filter($users, fn (int $number): bool => $number >= 10, ARRAY_FILTER_USE_KEY))],
                'users' => array_filter($users, fn (int $number): bool => $number >= 10, ARRAY_FILTER_USE_KEY), 'applications' => ['demo-islas-de-ingenio']],
        ];
        foreach ($campaigns as $campaign) {
            ['users' => $assigned, 'applications' => $slugs, 'code' => $code] = $campaign;
            $promotion = Promotion::query()->firstOrCreate(['code' => $code], [
                ...array_diff_key($campaign, ['code' => true, 'users' => true, 'applications' => true]),
                'created_by' => $admin->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->addMonths(3), 'is_active' => true,
            ]);
            if (! $promotion->wasRecentlyCreated || $assigned === []) {
                continue;
            }
            $promotion->applications()->attach(Application::query()->whereIn('slug', $slugs)->pluck('id')->all());
            $promotion->users()->attach(collect($assigned)->mapWithKeys(fn (User $user): array => [$user->id => ['assigned_at' => now()]])->all());
        }
    }

    private function account(string $identifier, string $name, UserRole $role): User
    {
        $number = (int) preg_replace('/\D/', '', $identifier);
        $demographics = $role === UserRole::User
            ? [self::GENDERS[$number % count(self::GENDERS)], self::BIRTH_DATES[$number % count(self::BIRTH_DATES)]]
            : ['prefer_not_to_say', '1990-06-15'];

        return User::query()->firstOrCreate(['email' => "{$identifier}@appnova.test"], [
            'name' => $name, 'password' => self::PASSWORD, 'gender' => $demographics[0],
            'birth_date' => $demographics[1], 'role' => $role, 'status' => UserStatus::Active,
        ]);
    }

    /**
     * Simulated PayPal purchases spread over the last months, with the 3% store commission.
     *
     * @param  array<int, User>  $users
     */
    private function purchases(Application $application, array $users, int $index): void
    {
        foreach ($users as $number => $user) {
            if ($number > 3 + $index % 3) {
                continue;
            }
            $date = now()->subDays(3 + ($number * 23 + $index * 7) % 150)->subHours($index);
            $payment = $this->completedPayment($user, $application, PaymentPurpose::ApplicationPurchase, (string) $application->price, "DEMO-ORDER-{$application->id}-{$user->id}", $date);
            $download = Download::query()->firstOrCreate(['user_id' => $user->id, 'application_id' => $application->id], [
                'payment_id' => $payment->id, 'downloaded_at' => $date, 'price_paid' => $application->price,
                ...CapturePayment::breakdown((string) $application->price),
            ]);
            if ($download->payment_id !== $payment->id || $download->earning()->exists()) {
                continue;
            }
            $earning = $download->earning()->create([
                'developer_id' => $application->developer_id, 'gross_amount' => $download->price_paid,
                'commission_amount' => $download->store_commission, 'net_amount' => $download->developer_net,
                'status' => EarningStatus::Available, 'available_at' => $date,
            ]);
            $earning->forceFill(['created_at' => $date, 'updated_at' => $date])->saveQuietly();
        }
    }

    private function completedPayment(User $user, ?Application $application, PaymentPurpose $purpose, string $amount, string $orderId, CarbonInterface $date): Payment
    {
        $payment = Payment::query()->firstOrCreate(['provider_order_id' => $orderId], [
            'user_id' => $user->id, 'application_id' => $application?->id, 'purpose' => $purpose,
            'provider_capture_id' => str_replace('ORDER', 'CAPTURE', $orderId), 'amount' => $amount,
            'currency' => (string) config('services.paypal.currency', 'USD'), 'status' => PaymentStatus::Completed, 'paid_at' => $date,
        ]);
        if ($payment->wasRecentlyCreated) {
            $payment->forceFill(['created_at' => $date, 'updated_at' => $date])->saveQuietly();
        }

        return $payment;
    }

    /** Existing collisions and edited credentials are left untouched. */
    private function eligible(User $user, UserRole $role): bool
    {
        return $user->role === $role && $user->status === UserStatus::Active
            && $user->birth_date->age >= 18 && Hash::check(self::PASSWORD, $user->password);
    }

    /** @param array<int, User> $users */
    private function activity(Application $application, array $users, int $index, bool $withReviews): void
    {
        foreach ($users as $number => $user) {
            if ($number > 5 + $index % 6) {
                continue;
            }
            $date = now()->subDays($number % 2 === 0 ? 2 : 20)->subHours($index);
            Download::query()->firstOrCreate(['user_id' => $user->id, 'application_id' => $application->id], [
                'downloaded_at' => $date, 'price_paid' => 0, 'store_commission' => 0, 'developer_net' => 0,
            ]);
            if (! $withReviews || $number > 5 || $index % 4 === 2) {
                continue;
            }
            $review = Review::query()->firstOrCreate(['user_id' => $user->id, 'application_id' => $application->id], [
                'rating' => $number, 'body' => ['Necesita mejorar la navegación.', 'La idea es buena, pero echo en falta más opciones.', 'Cumple su función en el día a día.', 'Muy práctica y fácil de usar.', 'Una experiencia excelente, la recomiendo.'][$number - 1],
                'created_at' => $date->copy()->addHour(), 'updated_at' => $date->copy()->addHour(),
            ]);
            foreach ([14, 15] as $liker) {
                if (isset($users[$liker])) {
                    $review->likes()->syncWithoutDetaching([$users[$liker]->id => ['created_at' => now()->subDay()]]);
                }
            }
        }
    }
}
