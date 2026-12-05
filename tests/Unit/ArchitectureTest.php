<?php

arch('les contrôleurs n\'interrogent pas la base directement')
    ->expect('App\Http\Controllers')
    ->not->toUse(['Illuminate\Support\Facades\DB', 'App\Models']);

arch('les actions ignorent HTTP')
    ->expect('App\Actions')
    ->not->toUse(['Illuminate\Http\Request', 'Illuminate\Foundation\Http\FormRequest']);

arch('pas de fonctions de débogage oubliées')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();
