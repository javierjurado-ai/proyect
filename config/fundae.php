<?php

/*
 * Parámetros de la formación bonificada (FUNDAE) que usan los presupuestos.
 * Revísalos con vuestra gestoría cada año: son orientativos y no sustituyen a la aplicación de FUNDAE.
 */
return [
    // Módulo económico máximo por participante y hora (€). Formación programada por las empresas.
    'modulos' => [
        'PRESENCIAL'    => ['BASICO' => 9.00, 'SUPERIOR' => 13.00],
        'TELEFORMACION' => ['BASICO' => 7.50, 'SUPERIOR' => 7.50],
    ],

    // Cofinanciación privada mínima según la plantilla: [hasta N trabajadores => %]
    'cofinanciacion' => [
        5         => 0,
        9         => 5,
        49        => 10,
        249       => 20,
        PHP_INT_MAX => 40,
    ],

    // Límite de los costes de organización (% del coste total) según la plantilla
    'organizacion_maxima' => [
        5           => 20,
        9           => 15,
        PHP_INT_MAX => 10,
    ],

    // Reparto por defecto al proponer el desglose de un presupuesto (% sobre el total)
    'reparto_por_defecto' => [
        'indirectos'   => 10,  // los indirectos no pueden superar el 10 % del coste total
        'organizacion' => 10,
    ],

    // Crédito de formación = cuota de FP del año anterior × % según plantilla media.
    // De 1 a 5 trabajadores: importe fijo (minimo) en lugar de porcentaje. Todas tienen como mínimo ese importe.
    // Empresas de nueva creación y nuevos centros: por_incorporacion € por cada trabajador nuevo.
    'credito' => [
        'porcentajes'       => [9 => 100, 49 => 75, 249 => 60, PHP_INT_MAX => 50],
        'hasta_fijo'        => 5,
        'minimo'            => 420,
        'por_incorporacion' => 65,
        'aviso_diferencia'  => 5,   // % de diferencia entre el crédito de FUNDAE y el calculado para avisar
    ],

    // Días de validez por defecto de un presupuesto
    'validez_dias' => 30,

    // Comunicación de inicio del grupo: como mínimo 2 días naturales antes del comienzo
    'dias_comunicar_inicio' => 2,

    // Límites de impartición
    'duracion_minima'          => 2,   // horas: por debajo no se considera acción formativa
    'horas_dia_maximas'        => 8,   // horas por día, salvo que toda la acción sea una sola jornada
    'participantes_presencial' => 30,  // por grupo en presencial y mixta (el aula virtual cuenta como presencial)
    'participantes_por_tutor'  => 80,  // en teleformación

    // Asistencia mínima para que el participante finalice (y se bonifique su plaza)
    'asistencia_minima' => 75,

    // Diploma o certificado: como máximo dos meses después de terminar
    'dias_entregar_diploma' => 60,

    // Años que se guarda la documentación del grupo desde que termina
    'anios_custodia' => 4,

    // Responsable del grupo para el fichero de inicio cuando el curso no tiene coordinador (con teléfono de 9 a 12 cifras)
    'entidad' => [
        'responsable' => env('FUNDAE_RESPONSABLE'),
        'telefono'    => env('FUNDAE_TELEFONO'),
    ],
];
