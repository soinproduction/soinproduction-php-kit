# SP Media

ACF field `sp_universal_media` для выбора источника и режима вывода media в одном значении. Поддерживает Media Library image/video, YouTube, Vimeo, inline, Fancybox и background.

```php
->addField( 'media', 'sp_universal_media', [
	'sources'  => [ 'library', 'youtube', 'vimeo' ],
	'displays' => [ 'inline', 'fancybox', 'background' ],
	'responsive' => 1,
] )
```

`responsive` по умолчанию выключен. После включения поле показывает три вкладки
по модели SP Background Media: Desktop, Tablet и Mobile. Tablet/Mobile наследуют
ближайшее более широкое media, если оставлены пустыми. Набор изображений выводится
через `<picture><source media="…">`; video, embed и смешанные варианты переключаются
scoped CSS media queries без дополнительного JS. Старое одиночное значение
переносится в `desktop` при первом сохранении responsive-поля.

Публичные helpers `sp_get_universal_media()` и `display_universal_media()` нормализуют и выводят значение. Полный формат и опции описаны в `README.en.md`.


## Пропорции и позиционирование

В настройках поля ACF доступны Enable aspect ratios, редактируемый Aspect ratios,
Default aspect ratio и Enable positioning. Новые возможности по умолчанию
выключены: прежние поля и значения сохраняют своё поведение.

```php
->addField('media', 'sp_universal_media', [
    'allow_aspect_ratio' => 1,
    'aspect_ratios' => "1:1\n4:3\n3:2\n16:9\n3:4\n21:9 : Cinema",
    'default_aspect_ratio' => 'default',
    'allow_position' => 1,
])
```

Каждая строка — положительные ширина:высота, необязательно с подписью после
дополнительного ` : `. Для PHP также поддерживаются список пропорций и массив
`пропорция => подпись`. Default доступен всегда; стандартный набор — Default,
1:1, 4:3, 3:2, 16:9, 3:4. Зависимые от секции варианты, например Half Height,
задаются конкретными числами в конфигурации темы.

В редакторе страницы — кнопки и немедленный предпросмотр кадрирования. Точка
позиционирования выбирается кликом/перетаскиванием на сетке, стрелками (1%) или
Shift + стрелками (10%); Center возвращает 50% / 50%. Поддерживается обложка видео.
Выбора адаптива для этих настроек нет; у существующего responsive media один
общий `presentation` на корне значения.

В `presentation` сохраняются `aspect_ratio` (`default` либо `16:9` и т. п.),
`position_x` и `position_y` (0–100). Helpers нормализуют и применяют настройки во
всех режимах вывода; исходник полноразмерного popup не меняется. Default с центром
не добавляет рамку, одно позиционирование не меняет геометрию. Отключение контролов
не стирает сохранённые значения: для отмены эффекта сначала выберите Default.
Полный контракт и поведение defaults описаны в README.en.md.


## Необязательная форма перед воспроизведением

При включённом модуле `sp-content-access` настройка `allow_form_gate => 1` добавляет
Access → Public / Form required и выбор модалки. Свойство `access` хранится отдельно
от playback и presentation. Старые ключи полей и поведение по умолчанию сохранены.
Подробнее: `plugins/sp-content-access/README.md`.
