<?php

return [
    // CIF de la empresa propia: la que emite facturas y albaranes y es dueña del material.
    // Si no se indica, se usa la primera empresa con rol FORMADORA.
    'cif' => env('EMPRESA_CIF'),
];
