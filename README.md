# APages — платформа партнёрских лендингов: запуск и работа

Сервис собирает лендинги из блоков, отдаёт их посетителям (напрямую, через трекер Keitaro или на припаркованном домене покупателя) и принимает лиды с отправкой в партнёрскую сеть.

Стек: Laravel 13, PHP 8.4, Filament 5 (админка `/admin`), Livewire 4, Pest 5, Tailwind v4 CLI (сборка CSS лендинга в рантайме), PHPStan level 7.

---

## 1. Как устроен поток

1. В админке создаются сущности: вертикаль → партнёрская сеть → оффер → компоненты → стори → лендинг.
2. Лендинг собирается `LandingBuilderService`: склейка стори с компонентами → компиляция Tailwind CSS → обфускация классов (если включена) → минификация → запись в кэш (`landing_compiled_{slug}`).
3. Отдача страницы:
   - `/preview/{slug}` — предпросмотр для сотрудника, только после входа в админку;
   - `/render/{slug}` — для трекера, доступ по заголовку `X-Render-Token`;
   - корень припаркованного домена — покупательский домен без токена (см. раздел 9).
4. Лид: `POST /api/leads` → запись в БД → задача `SendLeadToNetworkJob` → вебхук партнёрки. Неудачные лиды можно переотправить из админки.

---

## 2. Требования

- PHP 8.4 с расширениями `pdo_sqlite` (локально) или `pdo_pgsql`/`pdo_mysql` (прод), `gd` с WebP, `mbstring`, `openssl`, `curl`.
- Composer 2.
- Node.js 20+ — нужен **в рантайме** для компиляции Tailwind при сборке лендинга (не только для `npm run build`).
- Локально: OSPanel с PHP 8.4 (проект уже настроен, `public/` как web root).
- Прод: Linux, nginx, php8.4-fpm, PostgreSQL/MySQL, Redis, Supervisor.

---

## 3. Быстрый старт (локально)

Проект уже сконфигурирован в OSPanel: откройте **https://apages-app.local/admin**.

Если поднимаете с нуля или через встроенный сервер:

```powershell
composer install
Copy-Item .env.example .env      # если .env ещё нет
php artisan key:generate
php artisan migrate
npm install
npm run build
php artisan db:seed --class=StageOneSeeder
php artisan serve                # http://127.0.0.1:8000
php artisan queue:work           # отдельный терминал, обязателен
```

Или одной командой всё сразу: `composer run dev` (сервер + очередь + Vite).

Важно про `APP_URL`: подписанные ссылки `/thanks/{lead}` и абсолютный `apiBase` в `/render` строятся от `APP_URL`. Если работаете через OSPanel, поставьте `APP_URL=https://apages-app.local`, иначе редирект после заявки будет уводить на `localhost:8000`.

`npm run build` нужен для ассетов админки. Ошибка «Unable to locate file in Vite manifest» — признак того, что сборка не выполнена.

---

## 4. Доступ в админку

- URL: `/admin` (Filament, стандартный guard `web`, пускает только `is_admin = true`).
- При первом запуске `StageOneSeeder` создаёт администратора **admin@apages.local** и печатает случайный пароль **один раз** в консоль. Сохраните его.
- Пользователь без `is_admin` получает 403.
- Пароль забыт — сброс через tinker:

```
php artisan tinker
>>> $u = App\Models\User::where('email', 'admin@apages.local')->firstOrFail();
>>> $u->password = 'НовыйПароль123';
>>> $u->is_admin = true;
>>> $u->save();
```

Новый администратор:

```
php artisan tinker
>>> App\Models\User::forceCreate(['name' => 'Admin', 'email' => 'boss@example.com', 'password' => 'Пароль123', 'is_admin' => true]);
```

---

## 5. Демо-данные

```powershell
php artisan db:seed --class=StageOneSeeder
```

Создаёт вертикаль, сеть, оффер, компоненты, стори, демо-лендинг `chondrodox-si-demo`, демо-лид и (локально) администратора. Команда идемпотентна, но работает только в `local`/`testing`. На проде её запускать нельзя — она сознательно бросает исключение.

Если в локальной очереди остались старые задачи, их видно через `php artisan queue:failed`; демо-вебхук `partner.test` недоступен, поэтому демо-лид может стать `failed` — это удобный сценарий для проверки кнопки «Повторить».

---

## 6. Рабочий цикл в админке

Порядок создания важен: селекты фильтруются по вертикали и признаку активности.

1. **Вертикали** — название, slug.
2. **Партнёрские сети** — название, `driver = webhook`, `config` (JSON, например `{"base_url":"https://partner.example/api"}`), активность.
3. **Офферы** — вертикаль, сеть, geo, язык, валюта, старая/новая цена, `network_config` (JSON: `webhook_url`, `external_offer_id`), скрипты `head_scripts` / `body_scripts` / `thanks_scripts`, активность.

Драйверы партнёрских сетей (`driver`):

- `webhook` — универсальный постбэк: адрес берётся из `offer.network_config.webhook_url`, иначе из `network.config.base_url`; в теле `name`, `phone`, `ip`, `subid`, `offer_id`.
- `shakes` (он же `shakes_pro`) — API заявок Shakes.pro: сеть хранит `config = {"api_key":"...","base_url":"https://<домен приёма>/?r=/api/order/in"}` (ключ уходит в query, `base_url` можно не указывать — тогда используется публичный эндпоинт), оффер — `network_config = {"offer_id":"...","stream_code":"...","landing_url":"..."}`; `subid` лида уходит в `sub1`. В Shakes.pro настройте постбэк на `{subid}` из Keitaro, иначе апрувы не вернутся в трекер.
4. **Компоненты** — вертикаль или пусто (универсальный), тип: `header`, `footer`, `order_form`, `comments`, `custom`; HTML с Tailwind-классами; активность.
5. **Стори** — вертикаль, название, `title`, `meta_description`, контент:
   - маркеры компонентов: `[[HEADER]]`, `[[FOOTER]]`, `[[ORDER_FORM]]`, `[[COMMENTS]]`, `[[CUSTOM]]`;
   - переменные: `{{product_name}}`, `{{price_old}}`, `{{price_new}}`, `{{currency}}`, `{{current_date}}`;
   - макросы визита: `{{subid}}`, `{{pixel}}`, `{{city}}`, `{{landing_id}}`, `{{offer_id}}` — подставляются на лету, в кэше остаются как есть;
   - `[[CHUNK]]` — граница ленивого блока (второй и следующие блоки подгружаются по режиму загрузки).
6. **Лендинги** — оффер → стори → `slug` (только `a-z0-9` и дефисы) → `domain` (пусто, если парковки нет) → компоненты по маркерам → режим загрузки:
   - `Instant` — всё сразу;
   - `Chunks on interaction` — по скроллу/взаимодействию;
   - `Chunks on timer` — по таймеру (`delay_ms`, 100–600000);
   - `Whitepage swap` — первым блоком отдельная whitepage-стори.
   - `obfuscation_enabled` — хеширование CSS-классов (seed генерируется сам), действие **«Переуникализировать»** выдаёт новый seed.
7. Кэш лендинга сбрасывается автоматически при сохранении самого лендинга, оффера, стори или компонента. Ручной сброс не нужен.

---

## 7. Проверка лендинга

- **Превью** (нужен вход в админку): `https://apages-app.local/preview/chondrodox-si-demo?subid=test`.
  `?fresh=1` принудительно пересобирает кэш (запускает Tailwind, поэтому только для авторизованных).
- **Render для трекера**: `GET /render/{slug}?subid=...&pixel=...&city=...` с заголовком
  `X-Render-Token: <KEITARO_RENDER_TOKEN>`. Без токена или с неверным — 403. Если `KEITARO_RENDER_TOKEN` пуст, эндпоинт закрыт полностью.
- **Чанки**: `GET /api/c/{slug}/{index}` — HTML блока с текущими макросами, `Access-Control-Allow-Origin: *`.
- **Заявка**: `POST /api/leads` (JSON или form-data) с полями `landing_id`, `phone`, `name`, `subid`; honeypot-поле `website` должно быть пустым; лимит 60 запросов/мин. Ответ: `{"ok":true,"redirect":"<подписанная ссылка /thanks/{id}>"}`.
- **Thanks-страница**: открывается только по подписанной ссылке (2 часа), иначе 403.

Быстрая проверка из PowerShell:

```powershell
curl.exe -i "https://apages-app.local/preview/chondrodox-si-demo"
curl.exe -i -H "X-Render-Token: <токен>" "https://apages-app.local/render/chondrodox-si-demo?subid=test"
```

---

## 8. Очередь, кэш и прогрев

**Очередь обязательна.** Без воркера лиды остаются в статусе `Pending`.

```powershell
php artisan queue:work               # локально
php artisan queue:work --once        # обработать одну задачу
php artisan queue:failed             # список сбойных задач
php artisan queue:retry all          # повторить все
php artisan queue:flush              # очистить сбойные
```

На проде очередь поднимает Supervisor: `deploy/supervisor/apages-worker.conf` (2 процесса, redis, `--tries=4 --timeout=120`).

**Кэш лендингов:**
- ключи `landing_compiled_{slug}` и `landing_domain_{host}`;
- сборка дорогая (Tailwind), поэтому кэш не чистится «на всякий случай»;
- `php artisan cache:clear` стирает собранные лендинги — сразу после него выполните прогрев;
- `php artisan landings:warm` — поставить в очередь сборку всех лендингов (дубли на один лендинг схлопываются: задача уникальна);
- `php artisan landings:warm --sync` — собрать сразу, последовательно (для деплоя).

---

## 9. Парковка домена покупателя

1. В лендинге заполнить `domain`, например `promo.example.com` (без схемы и пути).
2. DNS: A-запись на IP сервера (или проксирование Cloudflare).
3. Домен должен попадать на этот же сервер и **не** входить в `ADMIN_HOSTS`.
4. Проверка: `https://promo.example.com/` отдаёт лендинг, `/admin` и `/preview/*` — 404, `/api/leads`, `/api/c/*`, `/thanks/*` работают.

На паркованном домене все URL относительные, токен не нужен, `?fresh=1` игнорируется намеренно (публичная пересборка = spawn Node на каждый запрос).

`ADMIN_HOSTS` — список хостов, которые обслуживают админку и `/render` (по умолчанию `localhost,127.0.0.1,::1` + хост из `APP_URL`). Всё остальное считается парковкой.

Нюанс: Cloudflare Origin Certificate привязан к зоне. Произвольные домены покупателей без своего сервера требуют Cloudflare for SaaS (custom hostnames).

---

## 10. Тесты и проверки качества

```powershell
vendor/bin/pest --compact
vendor/bin/pest tests/Feature/HardeningTest.php
vendor/bin/phpstan analyse --no-progress --memory-limit=1G
vendor/bin/pint --format agent app tests routes config bootstrap/app.php
composer test        # lint:check + phpstan + artisan test
```

`pint --dirty` не работает: каталог не является git-репозиторием, пути нужно указывать явно.

---

## 11. Боевой деплой (VPS)

1. Код в `/var/www/apages-app`, владелец `www-data` для `storage/` и `bootstrap/cache/`.
2. `.env` (production):
   ```dotenv
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://panel.example.com
   DB_CONNECTION=pgsql
   CACHE_STORE=redis
   QUEUE_CONNECTION=redis
   REDIS_QUEUE_RETRY_AFTER=180
   SESSION_DRIVER=redis
   KEITARO_RENDER_TOKEN=<длинный случайный секрет>
   ADMIN_HOSTS=panel.example.com
   TAILWIND_NODE_BINARY=/usr/bin/node
   ```
3. Сборка и миграции:
   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci && npm run build
   php artisan key:generate --force   # только при первом деплое
   php artisan migrate --force
   ```
4. Кэши и прогрев:
   ```bash
   php artisan optimize
   php artisan cache:clear
   php artisan landings:warm --sync
   ```
5. nginx: `deploy/nginx/apages-app.conf` → `sites-available`, symlink, `nginx -t && systemctl reload nginx`. Конфиг — catch-all с Cloudflare Origin-сертификатом и `fastcgi_param HTTP_HOST $http_host;`.
6. Supervisor: `deploy/supervisor/apages-worker.conf` → `conf.d`, затем
   ```bash
   supervisorctl reread && supervisorctl update
   ```
7. Проверка после деплоя: `/admin` → 200 или редирект на логин; `/preview/{slug}` → 302; лендинг с домена → 200; тестовая заявка доходит до партнёрки; `storage/logs/worker.log` без ошибок.

Планировщик в проекте не настроен, отдельный cron на `schedule:run` не требуется.

---

## 12. Диагностика

| Симптом | Причина | Что делать |
| --- | --- | --- |
| Лендинг без стилей, «Unable to locate file in Vite manifest» | Не собраны ассеты | `npm run build` (или `npm run dev`) |
| Лиды висят `Pending` | Не запущен воркер | `php artisan queue:work` / проверить Supervisor |
| Ошибка 500 при первом открытии лендинга | Не найден Node для Tailwind | Задать `TAILWIND_NODE_BINARY`, проверить `storage/logs/laravel.log` |
| `/preview/...` уводит на `/admin/login` | Нет авторизации | Это ожидаемое поведение, войдите в админку |
| `/render/...` → 403 | Токен пуст или не совпал | Проверить `KEITARO_RENDER_TOKEN` и `X-Render-Token`; после правки `.env` — `php artisan config:clear` |
| Паркованный домен → 404 | `domain` не заполнен / не совпал, устарел кэш, DNS, хост попал в `ADMIN_HOSTS` | Сохранить лендинг (сброс кэша), проверить DNS и `ADMIN_HOSTS` |
| Изменил стори, а лендинг старый | Открыт кэш, инвалидация не сработала | Сохранить сущность или превью с `?fresh=1`, затем `landings:warm --sync` |
| 403 в админке | У пользователя нет `is_admin` | Выдать флаг через tinker |
| После `cache:clear` всё медленно | Пустой кэш лендингов | `php artisan landings:warm --sync` |

---

## 13. Шпаргалка

```powershell
php artisan about                          # среда, версии, драйверы
php artisan route:list --path=preview      # маршруты и middleware
php artisan migrate --force                # миграции
php artisan db:seed --class=StageOneSeeder # демо-данные (только local/testing)
php artisan queue:work                     # воркер
php artisan landings:warm [--sync]         # прогрев кэша лендингов
php artisan optimize                       # config/route/view кэш на проде
php artisan cache:clear                    # сброс кэша (затем прогрев)
vendor/bin/pest --compact                  # тесты
vendor/bin/phpstan analyse                 # статический анализ
vendor/bin/pint --format agent app tests routes config bootstrap/app.php
```
