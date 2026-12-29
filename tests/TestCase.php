<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** As if this student had passed the test of the class. */
    protected function passes(\App\Models\User $user, int $class): void { \App\Models\TestResult::updateOrCreate(['study_class_id' => $class, 'user_id' => $user->id], ['best' => 80, 'last' => 80, 'tries' => 1, 'result' => [], 'passed_at' => now()]); }

    //
}
