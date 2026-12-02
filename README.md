# Zalik

**Zalik** — соціальний щоденник тренувань: зал, воркаут і статика в одному журналі,
статистика з картою активності, особисті рекорди й друзі, які бачать прогрес одне одного.

Це основний README проєкту: як запустити весь застосунок локально і як розгорнути його на сервері.

## Структура проєкту

Проєкт складається з двох репозиторіїв і папки з Docker-конфігом. Покладіть їх поруч:

```
zalik/
├── zalik-api/       ← бекенд, цей репозиторій: https://github.com/docktor10fps/zalik-api
├── zalik-web/       ← фронтенд: https://github.com/docktor10fps/zalik-web
└── zalik-docker/    ← Docker-конфіг: docker-compose.yml, php/, nginx/
```

Папки `zalik-docker` немає в git. **Її можна отримати в автора проєкту.**

```bash
mkdir zalik && cd zalik
git clone https://github.com/docktor10fps/zalik-api.git
git clone https://github.com/docktor10fps/zalik-web.git
# і покласти поруч папку zalik-docker
```

## Стек

- **Бекенд:** PHP 8.3+ (у Docker — 8.5), Laravel 13, Laravel Sanctum (Bearer-токени), MySQL 8
- **Фронтенд:** Vue 3 + TypeScript, Vite, Pinia, Vue Router, Material 3
- **Інфраструктура:** Docker Compose — PHP-FPM, nginx для API, MySQL і nginx із зібраним фронтендом

## Запуск локально

| | Що встановити | API | Застосунок |
| --- | --- | --- | --- |
| Варіант 1. У Docker | лише Docker | `http://localhost:8200` | `http://localhost:8201` |
| Варіант 2. Без Docker | PHP, Composer, MySQL, Node.js | `http://localhost:8200` | `http://localhost:5173` |

### Варіант 1. У Docker

Потрібен лише [Docker Desktop](https://www.docker.com/products/docker-desktop/) (на Linux — Docker Engine
з плагіном Compose). PHP, MySQL і Node.js працюють у контейнерах.

**1. Налаштування API:**

```bash
cd zalik-api
cp .env.example .env
```

У `.env` вписати `DB_PASSWORD` такий самий, як `MYSQL_PASSWORD` у `zalik-docker/docker-compose.yml`.
`DB_HOST=mysql` лишити як є: це назва контейнера з базою.

**2. Запуск усього проєкту:**

```bash
cd ../zalik-docker
docker compose up -d --build                         # API, база і фронтенд (перший раз — кілька хвилин)
docker compose exec app composer install             # залежності PHP
docker compose exec app php artisan key:generate     # ключ шифрування
docker compose exec app php artisan migrate --seed   # таблиці й каталог вправ
```

Відкрийте `http://localhost:8201` і зареєструйтеся.

- MySQL доступний з комп'ютера на порту `3309` (наприклад, для DBeaver).
- Фронтенд у Docker — це готова збірка. Після змін у коді `zalik-web` її треба перезібрати:
  `docker compose up -d --build web`. Для розробки з миттєвим оновленням зручніше `npm run dev`
  (варіант 2, крок 3), він працює паралельно на порту `5173`.
- Зупинити все: `docker compose down`. Дані бази лишаються в томі `mysql_data`.

### Варіант 2. Без Docker

Потрібно встановити:
- PHP 8.3 або новіший з розширеннями, які вимагає Laravel (зокрема `pdo_mysql` і `mbstring`);
- Composer;
- MySQL 8;
- Node.js 22.18+ або 24.12+.

**1. База даних.** Створити базу й користувача в MySQL:

```sql
CREATE DATABASE zalik CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'zalik'@'localhost' IDENTIFIED BY 'your-password';
GRANT ALL PRIVILEGES ON zalik.* TO 'zalik'@'localhost';
```

**2. API:**

```bash
cd zalik-api
composer install
cp .env.example .env
```

У `.env` змінити підключення до бази:

```dotenv
DB_HOST=127.0.0.1
DB_PASSWORD=your-password
```

Далі:

```bash
php artisan key:generate      # ключ шифрування застосунку
php artisan migrate --seed    # таблиці й каталог вправ
php artisan serve --port=8200 # API на http://localhost:8200
```

**3. Фронтенд** (в іншому терміналі):

```bash
cd zalik-web
npm install
cp .env.example .env          # адреса API, за замовчуванням http://localhost:8200/api
npm run dev                   # застосунок на http://localhost:5173
```

### Перевірка

- `http://localhost:8200/up` — сторінка «Application up» означає, що API працює.
- `http://localhost:8201` (Docker) або `http://localhost:5173` (`npm run dev`) — застосунок.

## Розгортання на сервер (Docker)

Схема така: на сервері працюють ті самі контейнери, що й локально. Перед ними стоїть реверс-проксі,
який приймає HTTPS і передає запити в контейнери.

```
браузер ──https──▶ your-domain.com      ──▶ Caddy ──▶ 127.0.0.1:8201  (zalik_web: фронтенд)
браузер ──https──▶ api.your-domain.com  ──▶ Caddy ──▶ 127.0.0.1:8200  (zalik_nginx → zalik_app: API)
                                                                       zalik_mysql: база, назовні закрита
```

### Що потрібно

- Linux-сервер (наприклад, Ubuntu 24.04) з публічною IP-адресою.
- Два домени (або піддомени) з DNS-записом типу `A` на IP сервера: `your-domain.com` і `api.your-domain.com`.
- Відкриті порти `80` і `443`. Інші порти назовні не потрібні.

### 1. Встановити Docker і Git

```bash
sudo apt update && sudo apt install -y git
curl -fsSL https://get.docker.com | sudo sh     # офіційний скрипт: Docker Engine + Compose
sudo usermod -aG docker $USER                   # щоб запускати docker без sudo (перезайти в SSH)
```

### 2. Отримати код

```bash
mkdir ~/zalik && cd ~/zalik
git clone https://github.com/docktor10fps/zalik-api.git
git clone https://github.com/docktor10fps/zalik-web.git
```

Папку `zalik-docker` скопіювати зі свого комп'ютера, наприклад:

```bash
scp -r zalik-docker user@server-ip:~/zalik/     # команда виконується на вашому комп'ютері
```

### 3. Налаштувати `zalik-docker`

У `docker-compose.yml`:

- **Паролі MySQL** (`MYSQL_ROOT_PASSWORD`, `MYSQL_PASSWORD`) замінити на свої довгі.
- **Секцію `ports` у `mysql` видалити**, щоб база не була доступна з інтернету.
- **Порти API і фронтенду прив'язати до `127.0.0.1`**, щоб до них діставався лише проксі:

  ```yaml
  nginx:
    ports:
      - "127.0.0.1:8200:80"
  web:
    ports:
      - "127.0.0.1:8201:80"
  ```

Поруч із `docker-compose.yml` створити файл `.env` з адресою API для фронтенду:

```dotenv
VITE_API_URL=https://api.your-domain.com/api
```

Vite вписує цю адресу в код фронтенду під час збірки. Після її зміни фронтенд треба перезібрати:
`docker compose up -d --build web`.

### 4. Налаштувати API

```bash
cd ~/zalik/zalik-api
cp .env.example .env
nano .env
```

Змінити:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.your-domain.com
LOG_LEVEL=warning
DB_PASSWORD=<той самий, що MYSQL_PASSWORD у docker-compose.yml>
```

`APP_DEBUG=false` обов'язковий: інакше при помилці API покаже деталі коду й налаштувань.

### 5. Запустити

```bash
cd ~/zalik/zalik-docker
docker compose up -d --build
docker compose exec app composer install --no-dev --optimize-autoloader
docker compose exec app php artisan key:generate --force
docker compose exec app php artisan migrate --seed --force
docker compose exec app php artisan optimize          # кеш конфігу й маршрутів
```

PHP у контейнері працює від користувача з UID 1000. Якщо API пише «Permission denied» для
`storage`, дати йому права на запис:

```bash
sudo chown -R 1000:1000 ~/zalik/zalik-api/storage ~/zalik/zalik-api/bootstrap/cache
```

### 6. HTTPS через Caddy

[Caddy](https://caddyserver.com/docs/install#debian-ubuntu-raspbian) сам отримує й оновлює
сертифікати Let's Encrypt. Після встановлення замінити вміст `/etc/caddy/Caddyfile`:

```caddy
your-domain.com {
    reverse_proxy 127.0.0.1:8201
}

api.your-domain.com {
    reverse_proxy 127.0.0.1:8200
}
```

```bash
sudo systemctl reload caddy
```

Якщо на сервері вже працює nginx, можна використати його замість Caddy:

```nginx
server {
    server_name api.your-domain.com;
    location / {
        proxy_pass http://127.0.0.1:8200;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
# так само для your-domain.com → 127.0.0.1:8201, потім: sudo certbot --nginx
```

API довіряє проксі з приватних мереж (`bootstrap/app.php`, `trustProxies`) і бере з
`X-Forwarded-For` справжню IP користувача. Без цього ліміт «10 спроб входу на хвилину з однієї IP»
був би спільним для всіх, бо всі запити приходили б з адреси проксі.

### 7. Перевірити

- `https://api.your-domain.com/up` — сторінка «Application up».
- `https://your-domain.com` — застосунок: зареєструватися, почати тренування.
- `docker compose ps` — усі чотири контейнери у стані `running`.

### Оновлення версії

```bash
cd ~/zalik/zalik-api && git pull
cd ~/zalik/zalik-web && git pull
cd ~/zalik/zalik-docker
docker compose up -d --build                                              # перезбирає фронтенд
docker compose exec app composer install --no-dev --optimize-autoloader
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize
```

### Резервна копія бази

```bash
cd ~/zalik/zalik-docker
docker compose exec -T mysql sh -c 'mysqldump -uzalik -p"$MYSQL_PASSWORD" zalik' > backup-$(date +%F).sql
```

Відновити з копії:

```bash
docker compose exec -T mysql sh -c 'mysql -uzalik -p"$MYSQL_PASSWORD" zalik' < backup-2026-12-02.sql
```

### Логи

```bash
docker compose logs -f app nginx web    # логи контейнерів
tail -f ~/zalik/zalik-api/storage/logs/laravel.log
```

### Без Docker

- API розгортається як звичайний Laravel-застосунок: PHP-FPM + nginx з коренем у `zalik-api/public`,
  далі ті самі команди без `docker compose exec app`.
- Фронтенд: `npm run build` з `VITE_API_URL` у `zalik-web/.env`, а потім папку `dist/` віддає будь-який
  вебсервер. Готовий конфіг nginx для SPA лежить у `zalik-web/docker/nginx.conf`.

## Змінні оточення

**API** (`zalik-api/.env`):

| Змінна | Для чого |
| --- | --- |
| `APP_URL` | Адреса API |
| `APP_KEY` | Ключ шифрування, створює `php artisan key:generate` |
| `APP_ENV`, `APP_DEBUG` | `production` і `false` на сервері, щоб помилки не показували деталі коду |
| `APP_USER_TIMEZONE` | Часовий пояс, у якому рахуються дні статистики (`Europe/Kyiv`) |
| `DB_HOST` | `mysql` у Docker, `127.0.0.1` без Docker |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Підключення до MySQL, мають збігатися з `MYSQL_*` у docker-compose |

**Docker** (`zalik-docker/.env`, необов'язковий локально):

| Змінна | Для чого |
| --- | --- |
| `VITE_API_URL` | Адреса API для фронтенду, вшивається під час збірки. За замовчуванням `http://localhost:8200/api` |

**Фронтенд без Docker** (`zalik-web/.env`): та сама `VITE_API_URL`.

## API

Усі маршрути мають префікс `/api`. Крім реєстрації й входу, кожен запит потребує заголовка
`Authorization: Bearer <token>`.

| Метод | Маршрут | Що робить |
| --- | --- | --- |
| POST | `/auth/register`, `/auth/login` | Реєстрація і вхід, повертають токен (не більше 10 спроб на хвилину) |
| POST | `/auth/logout` | Вихід: видаляє поточний токен |
| GET | `/auth/me` | Поточний користувач |
| GET, POST, PUT, DELETE | `/exercises` | Каталог вправ і власні вправи користувача |
| GET, POST, PUT, DELETE | `/workouts` | Тренування-шаблони: які вправи і скільки підходів планується |
| GET, POST, PUT, DELETE | `/workout-sessions` | Проведені тренування: історія з пагінацією, старт, нотатки |
| POST | `/workout-sessions/{id}/finish` | Завершити тренування |
| POST | `/workout-sessions/{id}/sets` | Записати підхід |
| PUT, DELETE | `/session-sets/{id}` | Виправити або видалити підхід |
| GET | `/stats` | Моя статистика: карта активності за рік, підсумки за місяць і за весь час, рекорди |
| GET | `/users/{id}/stats` | Те саме для друга (лише для друзів) |
| GET, POST, DELETE | `/friendships` | Друзі й запити: надіслати за email, відхилити, скасувати, видалити з друзів |
| POST | `/friendships/{id}/accept` | Прийняти запит у друзі |

## Як влаштований бекенд

Запит проходить шлях **FormRequest → Controller → Service → Model → Resource**:

- `app/Http/Requests` — валідація вхідних даних;
- `app/Http/Controllers` — тонкі контролери: перевірити доступ, викликати сервіс, віддати відповідь;
- `app/Services` — уся бізнес-логіка;
- `app/Policies` — хто що може: власник бачить свої записи, друг — статистику, адміністратор — усе (`Gate::before`);
- `app/Http/Resources` — форма JSON-відповідей.

Розширюваність тримається на enum-реєстрах: `StatsSectionEnum`, `StatsTotalEnum`, `ExerciseMetricEnum`.
Кожен case вказує на свій клас. Новий блок статистики чи нова плитка — це новий клас і один рядок
в enum, без змін у сервісі.

Час зберігається в UTC. Дні для статистики рахуються в часовому поясі `APP_USER_TIMEZONE`.

Про будову фронтенду — у [README zalik-web](https://github.com/docktor10fps/zalik-web#readme).

## Корисні команди

У Docker кожну команду `php artisan ...` запускайте через `docker compose exec app` з папки `zalik-docker`.

```bash
php artisan route:list --path=api     # усі маршрути API
php artisan migrate:status            # які міграції застосовано
```

Зробити користувача адміністратором:

```bash
php artisan tinker --execute="App\Models\User::where('email', 'you@example.com')->update(['role' => 'admin'])"
```
