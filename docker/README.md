# Разработка

На стенде два сайта и одна MySQL 8.0:

| Сервис | Что внутри | Адрес по умолчанию |
|--------|------------|--------------------|
| `modx2` | MODX 2.8.6, PHP 7.4 | http://localhost:8023/manager/ |
| `modx3` | MODX 3.2.4, PHP 8.3 | http://localhost:8033/manager/ |
| `db` | MySQL 8.0, базы `modx2` и `modx3` | `localhost:13313`, пользователь `modx` / `modx` |
| `adminer` | Adminer | http://localhost:8082/ (сервер `db`) |

Нужны Docker и Docker Compose v2.

## Запуск

```bash
cp .env.example .env   # порты, логин и пароль менеджера, ваш UID/GID
docker compose up -d
```

Без `.env` стенд тоже запустится, со значениями из `.env.example`. Порты открыты только на `127.0.0.1`. Вход в менеджер: `admin` / `modxnotes-dev`.

На первом запуске контейнер копирует MODX в свой том и ставит его через CLI-установщик. Логин и пароль берутся из `.env` только в этот момент, поэтому если поменять их позже, нужна переустановка через `docker compose down -v`. `modx3` стартует после того, как `modx2` поднялся, обычно через полминуты.

Выключить стенд: `docker compose down`. Сайты и база останутся в томах. Удалить и их: `docker compose down -v`, следующий запуск поставит MODX заново.

## Исходники без сборки

Репозиторий смонтирован в оба контейнера в `/extra/modxNotes`, а `core/components/modxnotes` и `assets/components/modxnotes` на сайтах сделаны симлинками на него. Правки PHP видны после обновления страницы, правки страницы заметок в `src/` видны после `bun run build` или сразу с dev server Vite (см. ниже). Словари MODX кэширует, их правки появятся после очистки кэша в менеджере или перезапуска контейнера.

При каждом старте контейнер запускает `docker/modx.php link`. Скрипт регистрирует namespace `modxnotes`, пункт меню `modxNotes` и создаёт таблицу, если её ещё нет. На `modx2` он же генерирует классы модели из `model/schema/modxnotes.mysql.schema.xml` в `core/components/modxnotes/model/modxnotes/`. Классы лежат в git в формате xPDO 2, MODX 3 их тоже читает.

Если схема поменялась, перезапустите стенд и закоммитьте изменённые файлы модели:

```bash
docker compose restart modx2 modx3
```

Генератор перезаписывает `metadata.mysql.php` и `mysql/*.map.inc.php`, а существующие классы `*.class.php` не трогает. Не удаляйте папку `model/modxnotes/` целиком: в ней лежит слой совместимости `compat.inc.php`. Для существующей таблицы скрипт ничего не меняет: изменения колонок проверяются транспортной установкой (резолвер `tables`).

Сайты работают от пользователя с UID/GID из `.env`, так что всё, что они пишут в рабочую копию, принадлежит вам.

## Страница заметок с Vite

Обычно сайты стенда грузят готовый бандл из `assets/components/modxnotes/mgr/`, и после правки `src/` его нужно пересобрать (`bun run build`). Чтобы правки появлялись сразу, подключите страницу к dev server Vite:

```bash
bun install
bun run dev    # http://localhost:5173/
```

Впишите в `.env` адрес dev server и пересоздайте контейнеры, чтобы они получили переменную:

```bash
MODXNOTES_DEV_URL=http://localhost:5173/
```

```bash
docker compose up -d
```

С `MODXNOTES_DEV_URL` контроллер вместо бандла подключает `@vite/client` и `src/main.ts` с этого адреса, и правки Svelte применяются без перезагрузки страницы. Адрес открывает браузер, а не контейнер, поэтому здесь `localhost`. Если Vite не запущен, страница останется пустой: очистите переменную и снова выполните `docker compose up -d`.

Переменная читается только из окружения PHP. Системной настройки для неё нет, и на обычном сайте страница всегда грузит бандл.

## Сборка и установка пакета

```bash
docker/package.sh
```

Скрипт собирает пакет на `modx2` командой `_build/build.php` с `PKG_DIST=1` (zip попадает в `_packages/`) и ставит его на `modx2` и `modx3`. Перед установкой симлинки на сайте удаляются, чтобы проверялись именно файлы из пакета. Вернуться к исходникам:

```bash
docker compose restart modx2 modx3
```

Любой другой zip ставится так. Сначала удалите симлинки, иначе файлы пакета запишутся поверх рабочей копии:

```bash
docker compose exec modx3 rm -rf /var/www/html/core/components/modxnotes /var/www/html/assets/components/modxnotes
docker compose exec -u www-data modx3 php /extra/modxNotes/docker/modx.php install /extra/modxNotes/_packages/<файл>.transport.zip
```

## Осторожно

- Не удаляйте и не переустанавливайте пакет через «Установщик», пока на сайте стоят симлинки. Удаление сотрёт файлы рабочей копии, переустановка перезапишет их файлами из пакета. Сначала выполните `docker/package.sh`, после него на сайте лежат копии.
- Не кладите `config.core.php` в корень репозитория: `connector.php` найдёт его раньше файла стенда.
- Не монтируйте репозиторий в `Extras/modxNotes` внутри сайта. Резолвер `_build/resolvers/_symlinks.php` при сборке без `PKG_DIST` заменит папки исходников симлинками.
