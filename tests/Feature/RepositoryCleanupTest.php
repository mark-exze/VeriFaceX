<?php

namespace Tests\Feature;

use Tests\TestCase;

class RepositoryCleanupTest extends TestCase
{
    public function test_registered_routes_have_unique_names_and_valid_controller_actions(): void
    {
        $names = [];
        foreach (app('router')->getRoutes() as $route) {
            if ($name = $route->getName()) {
                $this->assertArrayNotHasKey($name, $names, 'Duplicate route name: '.$name);
                $names[$name] = true;
            }
            $action = $route->getActionName();
            if (str_contains($action, '@')) {
                [$controller, $method] = explode('@', $action);
                $this->assertTrue(method_exists($controller, $method), $action);
            }
        }
        foreach (['admin.course-offerings', 'instructor.schedule', 'instructor.enrollment', 'student.schedule', 'evaluation.store'] as $name) {
            $this->assertArrayHasKey($name, $names);
        }
    }

    public function test_active_shared_views_replace_retired_partials(): void
    {
        foreach (['partials.attendance-analytics', 'layouts.partials.instructor-back-navigation', 'layouts.partials.student-back-navigation', 'admin.partials.back-navigation', 'instructor.partials.section-enrollment'] as $view) {
            $this->assertTrue(view()->exists($view), $view);
        }
        $dashboard = file_get_contents(resource_path('views/instructor/dashboard.blade.php'));
        $this->assertStringContainsString('partials.attendance-analytics', $dashboard);
        $retired = ['partials.instructor-offering-analytics', 'layouts.partials.back-navigation', 'admin.partials.workspace-sections'];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if ($file->isFile()) {
                $source = file_get_contents($file->getPathname());
                foreach ($retired as $view) {
                    $this->assertStringNotContainsString("'".$view."'", $source, $file->getPathname());
                }
            }
        }
    }
}
