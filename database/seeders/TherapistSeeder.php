<?php

namespace Database\Seeders;

use App\Models\Therapist;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Seeder;

class TherapistSeeder extends Seeder
{
    /**
     * Seed the eight demo therapists.
     */
    public function run(): void
    {
        // Names and contact numbers are fictional demo data.
        $therapists = [
            ['therapist_name' => 'Ella Mendoza', 'contact_number' => '09175550101'],
            ['therapist_name' => 'Faith Garcia', 'contact_number' => '09175550102'],
            ['therapist_name' => 'Grace Villanueva', 'contact_number' => '09175550103'],
            ['therapist_name' => 'Hazel Ramos', 'contact_number' => '09175550104'],
            ['therapist_name' => 'Irene Castillo', 'contact_number' => '09175550105'],
            ['therapist_name' => 'Jasmine Torres', 'contact_number' => '09175550106'],
            ['therapist_name' => 'Karen Dizon', 'contact_number' => '09175550107'],
            ['therapist_name' => 'Lea Navarro', 'contact_number' => '09175550108'],
        ];

        $usesSoftDeletes = in_array(SoftDeletes::class, class_uses_recursive(Therapist::class), true);

        foreach ($therapists as $attributes) {
            $query = $usesSoftDeletes
                ? Therapist::withTrashed()
                : Therapist::query();

            $therapist = $query->updateOrCreate(
                ['therapist_name' => $attributes['therapist_name']],
                [
                    'contact_number' => $attributes['contact_number'],
                    'availability_status' => 'available',
                    'is_active' => true,
                ],
            );

            if ($usesSoftDeletes && method_exists($therapist, 'trashed') && $therapist->trashed()) {
                $therapist->restore();
            }
        }
    }
}
