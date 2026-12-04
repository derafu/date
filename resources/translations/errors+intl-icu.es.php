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
    'The period is out of the years 1 to 9999.' =>
        'El período sale de los años 1 a 9999.',
    'The weekend cannot be every day of the week.' =>
        'El fin de semana no puede ser todos los días de la semana.',
    'The number of years must be {max} or less, {total} was given.' =>
        'El número de años debe ser {max} o menos, se indicó {total}.',
    'The date {date} is out of the years 1 to 9999.' =>
        'La fecha {date} está fuera de los años 1 a 9999.',
    'The number of steps {steps} leaves the years 1 to 9999.' =>
        'El número de pasos {steps} sale de los años 1 a 9999.',
    'The date {date} does not say the whole day and it says a time zone, so it cannot be read against the clock.' =>
        'La fecha {date} no indica el día completo e indica una zona horaria, por lo que no se puede leer contra el reloj.',
    'The date {date} is not written in any of the notations.' =>
        'La fecha {date} no está escrita en ninguna de las notaciones.',
    'A chain of notations needs at least one notation.' =>
        'Una cadena de notaciones necesita al menos una notación.',
    'The date {date} is not written in the notation {notation}.' =>
        'La fecha {date} no está escrita en la notación {notation}.',
    'The date {date} is not valid in the format {format}.' =>
        'La fecha {date} no es válida en el formato {format}.',
    'The year of the date {date} cannot be written in the notation {notation}.' =>
        'El año de la fecha {date} no se puede escribir en la notación {notation}.',
    'The offset of the date {date} has seconds, and the notation {notation} cannot write them.' =>
        'El desfase de la fecha {date} tiene segundos y la notación {notation} no los puede escribir.',
    'The date {date} has a smaller part of the second than the notation {notation} writes.' =>
        'La fecha {date} tiene una parte del segundo menor que la que escribe la notación {notation}.',
    'The date {date} does not exist in the time zone {zone}.' =>
        'La fecha {date} no existe en la zona horaria {zone}.',
    'Invalid time unit: {unit}.' =>
        'La unidad de tiempo {unit} no es válida.',
    'Invalid day: {year}-{month}-{day}.' =>
        'El día {year}-{month}-{day} no es válido.',
    'Invalid day text: {day}.' =>
        'El texto {day} no es un día, debe escribirse AAAA-MM-DD.',
    'The format {format} writes a time or a time zone, which a day does not have.' =>
        'El formato {format} escribe una hora o una zona horaria, que un día no tiene.',
    'Invalid month: {year}-{month}.' =>
        'El mes {year}-{month} no es válido.',
    'The month {month} cannot be written as a number AAAAMM: its year has less than four digits.' =>
        'El mes {month} no se puede escribir como un número AAAAMM: su año tiene menos de cuatro dígitos.',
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
