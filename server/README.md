# C.H.A.T. API on PHP and MariaDB

This is the replacement for the Node API in `api/`. It is being built one part
at a time and is not serving anybody yet: the live site runs on `api/` until
the switch is approved.

It answers the same URLs with the same JSON and the same cookies, so the web
and phone apps do not change. PHP 8.3, Slim 4 for routing, and plain SQL
through PDO. There is no process to keep running and nothing held in memory
between requests.

## What is here

| Part | State |
| --- | --- |
| Accounts, guests, sessions, Google sign-in, mail links | done |
| Tables for everything the Node API keeps in SQLite | done |
| Reflections, notes, tags, Bible passages, export and import | done |
| Copying the live data, `tools/copy-live.php` | done |
| AI, Studio, profiles, communities, messages | to come |

## Working on it

```sh
cd server
composer install
docker run -d -p 3306:3306 -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=chat_ci mariadb:11.8
export MYSQL_USER=root MYSQL_PASSWORD=root
composer test          # empties the database, which must be named *_ci or *_test
composer analyse
tools/compare.sh       # the same requests to both APIs, then to a copy; any difference fails
MYSQL_HOST=127.0.0.1 MYSQL_DATABASE=chat_ci composer serve
```

Settings have the names `.env.example` uses. They come from the environment, or
from the file `CHAT_ENV_FILE` names, or from `server/.env`.

## How it reaches the test site

Merging to `main` is the whole deployment. When the checks pass, CI builds the
web app and the API into one folder and commits it to `release/test-site`. The
host watches that branch and copies it into the site's public folder. To undo
a change, revert it on GitHub.

Settings and passwords are not in any branch. They live on the host in
`private/chat.env`, beside the public folder, with the names `.env.example`
uses.

## Copying the live data

The Node API keeps accounts in MariaDB and everything people write in a SQLite
file. `tools/copy-live.php` reads both and fills one new, empty database. It is
in the release, so on the host it is:

```sh
php app/tools/copy-live.php <chat.sqlite> <the Node .env> <the new chat.env>
```

- It only reads the old ones, so going back is pointing at them again.
- It refuses a database that has anything in it. To run it again, empty the new
  database first.
- It stops at any table, column or value it does not know, and at rows whose
  owner no longer exists. `--leave-out` copies everything else and names them.
- It is one transaction, and every row is read back and compared before it is
  kept.
- For the real move, stop the Node API first. Otherwise what is written during
  the copy stays behind.

Sign-ins survive, because session and device records are copied as they are.

## Database changes

The application brings the database up to date itself, on the first request
after a deployment, under a lock. Nobody runs a command.

- `001` to `010` are copies of the Node API's migrations and a test keeps them
  identical. Add new ones here, from `011` on.
- MariaDB commits each schema change as it runs, so a migration that fails half
  way starts again from the top. Write every statement so it can be repeated
  (`IF NOT EXISTS`).
- Only add. The version before this one has to keep working on the same
  database, because going back is how a bad deployment is undone.

## Where it differs from Node on purpose

- **Addresses are compared exactly**, and mail links go to the address stored on
  the account.
- **The list of signed-in devices works.** The Node API looks for it in SQLite
  while the sessions are in MariaDB.
- **Signing out everywhere else** no longer forgets the browser you are using.
- **Registering in a browser that remembers somebody else** gives it its own
  record instead of sharing theirs.
- **Mail goes out after the answer**, so nobody waits for the mail server and
  the time taken says nothing about whether an address has an account.
- **Request limits are counted in the database** rather than in memory, so they
  survive a restart.
- **A malformed body** is a 400 or 401 instead of a 500, and an unknown address
  answers 404 in JSON.
- A guest's tag history and AI allowance move with them when they sign in.
