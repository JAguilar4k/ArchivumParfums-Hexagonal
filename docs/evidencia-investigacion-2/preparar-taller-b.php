<?php

// Crea en la copia LOCAL un segundo taller ficticio con una cuenta por rol.
// Uso, desde la raíz del repositorio auditado: AUDIT_PASS_B='...' php preparar-taller-b.php
require __DIR__.'/vendor/autoload.php';
$app = require __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$now = now();
$taller = DB::table('talleres')->insertGetId(['nombre' => 'Taller B Auditoría', 'correo' => 'taller-b@auditoria.test', 'direccion' => 'Ficticia', 'activo' => true, 'capacidad_fisica' => 2, 'created_at' => $now, 'updated_at' => $now]);
$mecanico = DB::table('colaboradores')->insertGetId(['taller_id' => $taller, 'nombre' => 'Mecánico B', 'correo' => 'mecanico-b@auditoria.test', 'tipo' => 'mecanico', 'activo' => true, 'created_at' => $now, 'updated_at' => $now]);
foreach (['personal' => 'personal-b', 'dueno' => 'dueno-b', 'colaborador' => 'mecanico-b', 'cliente' => 'cliente-b'] as $rol => $usuario) {
    DB::table('users')->insert(['name' => "$rol B", 'email' => "$usuario@auditoria.test", 'password' => Hash::make(getenv('AUDIT_PASS_B')), 'rol' => $rol, 'taller_id' => $taller, 'colaborador_id' => $rol === 'colaborador' ? $mecanico : null, 'created_at' => $now, 'updated_at' => $now]);
}
echo "Taller B = $taller, mecánico B = $mecanico\n";
