<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Les tests de fonctionnalité utilisent la base MySQL « billetterie_testing »
| (voir phpunit.xml), remise à zéro à chaque test.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
