# SPINternational

An educational fruit machine: spin, hold a reel and answer a question to earn points.

## Install

You need PHP 8.3+, Composer, Node.js and MySQL.

1. Get the code and install everything:

   ```bash
   git clone https://github.com/Wschiks/SPINternational.git
   cd SPINternational
   composer install
   npm install
   ```

2. Make your settings file and fill in your database in `.env` (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`):

   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

3. Create the database tables and the questions:

   ```bash
   php artisan migrate --seed
   ```

4. Build the site and start it:

   ```bash
   npm run build
   php artisan serve
   ```

Open http://localhost:8000. Test account: `test@example.com` / `password`.

**After every `git pull`**, run `composer install`, `npm install`, `npm run build` and `php artisan migrate`.

**On the live server**, set `APP_ENV=production` and `APP_DEBUG=false` in `.env`.
Otherwise the developer answer hints can show up.

## Game settings

All game numbers are in **`config/spin.php`**: points, spin cost, REJECT/SKIP costs,
spins per round, free spins and the assist. Every setting has an explanation in the file.

1. Open `config/spin.php` and change a number.
2. Save and reload the game.
3. On the live server, also run `php artisan config:clear`.

### Assist (chance on three of a kind)

When two reels show the same symbol, the assist gives the third reel a bigger chance to match.
Settings use steps of 5%: `0` = 0%, `10` = 50%, `20` = 100%.

- **`general`** (0-20): one simple chance. When filled in, the advanced settings are ignored.
- **`general => null`**: use the advanced settings instead:
  - `base`: starting chance each round
  - `per_correct_answer`: extra chance for each correct answer in this round
  - `max`: the chance never goes above this
