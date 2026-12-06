<?php

/*
 * Bulgarian validation messages. Only the rules this application uses are translated;
 * anything else falls back to English (`APP_FALLBACK_LOCALE`).
 */
return [
    'array' => 'Полето „:attribute“ трябва да е списък.',
    'boolean' => 'Полето „:attribute“ трябва да е 1 или 0.',
    'after_or_equal' => 'Полето „:attribute“ трябва да е същата или по-късна дата от „:date“.',
    'date' => 'Полето „:attribute“ трябва да е валидна дата.',
    'date_format' => 'Полето „:attribute“ трябва да е дата във формат ГГГГ-ММ-ДД.',
    'distinct' => 'Полето „:attribute“ съдържа повтаряща се стойност.',
    'enum' => 'Избраната стойност за „:attribute“ е невалидна.',
    'exists' => 'Избраната стойност за „:attribute“ е невалидна.',
    'image' => 'Полето „:attribute“ трябва да е изображение.',
    'integer' => 'Полето „:attribute“ трябва да е цяло число.',
    'mimes' => 'Полето „:attribute“ трябва да е файл от тип: :values.',
    'uploaded' => 'Файлът „:attribute“ не можа да се качи. Проверете размера му (до 5 MB).',
    'between' => [
        'numeric' => 'Полето „:attribute“ трябва да е между :min и :max.',
    ],
    'min' => [
        'array' => 'Изберете поне :min за „:attribute“.',
        'numeric' => 'Полето „:attribute“ трябва да е поне :min.',
    ],
    'max' => [
        'array' => 'Полето „:attribute“ не може да има повече от :max елемента.',
        'file' => 'Файлът „:attribute“ не може да е по-голям от :max KB.',
        'string' => 'Полето „:attribute“ не може да е по-дълго от :max символа.',
    ],
    'required' => 'Полето „:attribute“ е задължително.',
    'string' => 'Полето „:attribute“ трябва да е текст.',
    'unique' => 'Вече има запис с такова „:attribute“.',
    'url' => 'Полето „:attribute“ трябва да е валиден линк (http или https).',

    // Custom rules (app/Rules).
    'slug_empty' => 'Полето „:attribute“ трябва да съдържа поне една буква или цифра.',
    'slug_too_long' => 'Полето „:attribute“ е твърде дълго (след преобразуване за адреса над :max символа).',
    'images_total' => 'Един инструмент може да има най-много :max снимки.',

    // A unique-index violation that validation could not see (`App\Support\UniqueViolation`).
    'tag_name_taken' => 'Вече има таг с такова име.',

    // Ratings and comments on a tool that is visible to the caller but not approved (`RequiresApprovedTool`).
    'tool_not_approved' => 'Инструментът още не е одобрен.',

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
        'images' => 'Снимки',
        'images.*' => 'Снимка',
        'remove_image_ids' => 'Снимки за премахване',
        'remove_image_ids.*' => 'Снимка за премахване',
        'search' => 'Търсене',
        'role' => 'Роля',
        'category' => 'Категория',
        'tag' => 'Таг',
        'page' => 'Страница',
        'mine' => 'Само моите',
        'status' => 'Статус',
        'q' => 'Търсене',
        'reason' => 'Причина',
        'updated_at' => 'Последна промяна',
        'action' => 'Действие',
        'user' => 'Потребител',
        'from' => 'От дата',
        'to' => 'До дата',
        'two_factor_policy' => 'Политика за двуфакторна защита',
        'code' => 'Код',
        'recovery_code' => 'Код за възстановяване',
        'rating' => 'Оценка',
        'body' => 'Коментар',
        'tool' => 'Инструмент',
    ],
];
