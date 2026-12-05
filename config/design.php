<?php

declare(strict_types=1);

// Листы проекта «Проект»: кто выпускает. Значения — из .env, в коде только имена.
return [
    'organization' => env('DESIGN_ORGANIZATION', 'ЭлектроСтрой Марий Эл'),
    'engineer' => env('DESIGN_ENGINEER', ''),
    'city' => env('DESIGN_CITY', 'Йошкар-Ола'),
];
