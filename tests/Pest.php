<?php

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Les tests de fonctionnalité utilisent la base MySQL « billetterie_testing »
| (voir phpunit.xml), remise à zéro à chaque test.
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
| Suite Integration : données réellement commitées (index FULLTEXT, verrous…).
| Plus lente : tables vidées avant chaque test au lieu d'une transaction annulée.
*/
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Integration');
