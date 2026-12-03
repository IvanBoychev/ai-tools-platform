<?php

/*
 * Bulgarian validation messages. Only the rules this application uses are translated;
 * anything else falls back to English (`APP_FALLBACK_LOCALE`).
 */
return [
    'array' => 'Полето „:attribute“ трябва да е списък.',
    'distinct' => 'Полето „:attribute“ съдържа повтаряща се стойност.',
    'enum' => 'Избраната стойност за „:attribute“ е невалидна.',
    'exists' => 'Избраната стойност за „:attribute“ е невалидна.',
    'integer' => 'Полето „:attribute“ трябва да е цяло число.',
    'min' => [
        'array' => 'Изберете поне :min за „:attribute“.',
        'numeric' => 'Полето „:attribute“ трябва да е поне :min.',
    ],
    'max' => [
        'array' => 'Полето „:attribute“ не може да има повече от :max елемента.',
        'string' => 'Полето „:attribute“ не може да е по-дълго от :max символа.',
    ],
    'required' => 'Полето „:attribute“ е задължително.',
    'string' => 'Полето „:attribute“ трябва да е текст.',
    'unique' => 'Вече има запис с такова „:attribute“.',
    'url' => 'Полето „:attribute“ трябва да е валиден линк (http или https).',

    // Custom rules (app/Rules).
    'slug_empty' => 'Полето „:attribute“ трябва да съдържа поне една буква или цифра.',
    'slug_too_long' => 'Полето „:attribute“ е твърде дълго (след преобразуване за адреса над :max символа).',

    'attributes' => [
        'name' => 'Име',
        'url' => 'Линк',
        'documentation_url' => 'Линк към документация',
        'description' => 'Описание',
        'usage' => 'Как се използва',
        'examples' => 'Примери',
        'category_ids' => 'Категории',
        'category_ids.*' => 'Категория',
        'roles' => 'Препоръчани роли',
        'roles.*' => 'Роля',
        'tags' => 'Тагове',
        'tags.*' => 'Таг',
        'search' => 'Търсене',
        'role' => 'Роля',
        'category' => 'Категория',
        'tag' => 'Таг',
        'page' => 'Страница',
    ],
];
