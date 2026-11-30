<?php

declare(strict_types=1);

/**
 * Derafu: Date - Months, periods, working days, date parsing and translatable date messages.
 *
 * Copyright (c) 2026 Esteban De La Fuente Rubio / Derafu <https://www.derafu.dev>
 * Licensed under the MIT License.
 * See LICENSE file for more details.
 */

return [
    'Invalid date string: {date}. {detail}' =>
        'La fecha {date} no es válida. {detail}',
    'The date {date} does not say the whole day and it says a time zone, so it cannot be read against the clock.' =>
        'La fecha {date} no indica el día completo e indica una zona horaria, por lo que no se puede leer contra el reloj.',
    'The date {date} is not valid in the format {format}.' =>
        'La fecha {date} no es válida en el formato {format}.',
    'The date {date} does not exist in the time zone {zone}.' =>
        'La fecha {date} no existe en la zona horaria {zone}.',
    'Invalid time unit: {unit}.' =>
        'La unidad de tiempo {unit} no es válida.',
    'Invalid month: {year}-{month}.' =>
        'El mes {year}-{month} no es válido.',
    'Invalid month text: {month}.' =>
        'El texto {month} no es un mes, debe escribirse AAAA-MM.',
    'Invalid month period: {period}.' =>
        'El período {period} no es un mes, debe escribirse AAAAMM.',
    'The end of the period {end} cannot be before its start {start}.' =>
        'El fin del período {end} no puede ser anterior a su inicio {start}.',
    'Invalid quarter: {quarter}.' =>
        'El trimestre {quarter} no es válido, debe ser de 1 a 4.',
    'Invalid semester: {semester}.' =>
        'El semestre {semester} no es válido, debe ser 1 o 2.',
    'The number of units of the period must be 1 or greater, {count} was given.' =>
        'El número de unidades del período debe ser 1 o mayor, se indicó {count}.',
    'The period from {start} to {end} must be in a single year.' =>
        'El período desde {start} hasta {end} debe estar en un solo año.',
    'The number of the working day must be 1 or greater, {number} was given.' =>
        'El número del día hábil debe ser 1 o mayor, se indicó {number}.',
];
