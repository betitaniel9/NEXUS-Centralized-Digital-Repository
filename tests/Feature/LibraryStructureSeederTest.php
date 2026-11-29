<?php

namespace Tests\Feature;

use Tests\Support\NexusTestCase;

/**
 * php spark db:seed LibraryStructureSeeder
 */
final class LibraryStructureSeederTest extends NexusTestCase
{
    private function seed(): void
    {
        ob_start(); // the seeder prints progress in the CLI
        try {
            \Config\Database::seeder()->setSilent(true)->call('App\Database\Seeds\LibraryStructureSeeder');
        } finally {
            ob_end_clean();
        }
    }

    public function testCreatesTheFixedSectionsAndYearLevels(): void
    {
        $this->db->query('DELETE FROM categories');
        $this->db->query('DELETE FROM year_levels');

        $this->seed();

        $this->assertSame(array_keys(config('Nexus')->sections), array_column($this->db->table('categories')->orderBy('category_id')->get()->getResultArray(), 'category_name'));
        $this->assertSame(config('Nexus')->yearLevels, array_column($this->db->table('year_levels')->orderBy('year_level_id')->get()->getResultArray(), 'year_level_name'));
    }

    public function testRunningTwiceAddsNothing(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(8, $this->countRows('categories'));
        $this->assertSame(4, $this->countRows('year_levels'));
    }

    public function testFixesCapitalisationAndKeepsIds(): void
    {
        $id = $this->yearId('1st year');
        $this->db->table('year_levels')->where('year_level_id', $id)->update(['year_level_name' => '1ST YEAR']);

        $this->seed();

        $this->assertSame('1st year', $this->db->table('year_levels')->where('year_level_id', $id)->get()->getRow()->year_level_name);
        $this->assertSame(4, $this->countRows('year_levels'));
    }

    public function testLibraryOrdersSectionsLikeTheLandingPage(): void
    {
        $names = array_column((new \App\Models\MaterialModel())->categorySummaries(), 'name');

        $this->assertSame(array_keys(config('Nexus')->sections), $names);
    }
}
