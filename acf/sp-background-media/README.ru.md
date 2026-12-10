# SP Background Media

`sp_background_media` — переиспользуемый ACF field type для адаптивного фона:

- изображение или видео с отдельными MP4, WEBM и poster;
- отдельные варианты Desktop, Tablet и Mobile;
- `cover` / `contain` и focal point по X/Y для каждого breakpoint;
- solid overlay или градиент из 2–8 color stops;
- overlay может сохраняться и выводиться без media attachment;
- frontend-хелперы для нормализации, рендера и определения representative overlay color.

```php
->addField( 'background', 'sp_background_media', [
	'label'         => __( 'Background', 'acf' ),
	'responsive'    => 1,
	'allow_video'   => 1,
	'allow_overlay' => 1,
] )
```

Для вывода используйте `display_background_media( $value )`, для нормализованных данных — `sp_get_background_media( $value )`, для выбора светлой/тёмной темы текста — `sp_background_media_overlay_color( $value )`.

Если все responsive-варианты — изображения, браузер выбирает их нативно из одного `<picture>` с `<source media>` для Mobile и Tablet. Video/mixed-варианты выводятся отдельными слоями и переключаются CSS media queries. Frontend-JavaScript для этого поля не подключается.

В video mode WEBM выводится первым, MP4 служит совместимым fallback, видео использует нативный muted autoplay, а полноразмерный poster показывается при `prefers-reduced-motion` средствами CSS. Старые значения с одним video attachment мигрируют автоматически.

Если тема определяет `sp_theme_breakpoint()`, модуль использует её breakpoint-конфигурацию. В остальных проектах значения можно передать фильтром `sp_background_media_breakpoints`; fallback — `576px` и `1024px`.

Полный контракт значения и примеры находятся в [README.en.md](README.en.md).


## Брейкпоинты отдельного вызова

`display_background_media( $value, [ 'breakpoints' => [ 'tablet' => 800, 'mobile' => 480 ] ] )`
переопределяет границы только для этого фона. `tablet` — граница Desktop/Tablet,
`mobile` — Tablet/Mobile. Можно передать только одну границу; вторая сохранит
значение темы/фильтра. Имена брейкпоинтов тема предварительно переводит в числа.

Параметр синхронно меняет `<source media>`, focal point, fit и видимость
image/video-слоёв. Для него выводятся локально ограниченные CSS-правила;
остальные фоны и глобальные настройки не затрагиваются. Без параметра старые
вызовы сохраняют прежнюю разметку, defaults и поведение. Вкладки и сохранённые
значения ACF не меняются.

## ACF field breakpoint settings

The field editor exposes `Tablet starts below` (`breakpoint_tablet`) and
`Mobile starts below` (`breakpoint_mobile`). Theme default preserves existing
behavior. Register named choices with `sp_background_media_breakpoint_options`,
returning a map such as `['mobile' => 480, 'small-tablet' => 800, 'tablet' => 1100]`.
The selected field definition is resolved when ACF formats its value, so ordinary
`display_background_media(get_field('background'))` calls honor it automatically.
Raw/unformatted ACF values require passing the resolved `breakpoints` explicitly.
Explicit render arguments take precedence. Stored media values and field keys
remain unchanged.
