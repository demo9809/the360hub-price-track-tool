# Installing on Hostinger shared hosting (no terminal needed)

Use this if you have Hostinger web hosting (a site such as `something.hostingersite.com`) and not your own server. Everything is done in your browser, in hPanel and one setup page. About 15 minutes.

You need the file **the360hub-hostinger-<version>.zip** (not the Docker zip).

## If you already uploaded the earlier version and see "403 Forbidden"

That happened because the project folders were placed in the site's main folder and there is no home page there. Do steps 1 to 5 below. They replace the files and fix it. In step 1 you can also delete the old files first. Also delete `storage/logs/laravel.log` if it is still there.

## Steps

1. **Upload the files.** hPanel, **Websites**, your site, **File Manager**, open `public_html`. Turn on **show hidden files** (settings icon, top right). Remove any old files of this tool from `public_html`. Upload the Hostinger zip into `public_html`, right click it, **Extract**, extract into `public_html` itself (not into a new folder), then delete the zip. You should now see `app`, `public`, `vendor`, `storage` and a file called `.htaccess` directly inside `public_html`.

2. **Choose the PHP version.** hPanel, your site, **Advanced, PHP Configuration**: pick **PHP 8.3 or newer**. On the Extensions tab make sure `mbstring`, `zip`, `curl`, `xml`, `fileinfo` and `pdo_mysql` are ticked.

3. **Create the database.** hPanel, **Databases, Management**. Create a MySQL database, a user and a password. Write the three down.

4. **Run the setup page.** Open `https://YOUR-SITE/setup.php`. The server check should be all OK (it tells you what to fix if not). Enter the database name, user and password, your login email and a password (at least 10 characters), and press **Install**.

5. **Two last things.** The page shows them:
   - Delete `public/setup.php` in the File Manager.
   - Add a **cron job** (hPanel, **Advanced, Cron Jobs**), every minute, with the command the setup page shows. This is what makes the competitor prices get checked. Without it the tool works, but nothing is checked automatically.

Then log in at `https://YOUR-SITE/login` and follow "After installing" in [INSTALL.md](INSTALL.md): connect WooCommerce, pick products, add links and costs.

## Good to know

- Only the `public` folder is shown to visitors. The `.htaccess` file in `public_html` blocks everything else (code, settings, logs). If you ever see a page that lists files such as `artisan` or `.env`, the `.htaccess` file is missing. Upload it again.
- The green **Check prices now** button works without the cron job, and is the quickest way to fill in prices after importing.
- Competitor checks run when the cron job fires (every minute, a short batch each time). On shared hosting this is slower than on your own server, which is fine for a few hundred links.
- A temporary hostingersite.com address is fine for trying it. Use your real domain later: connect it in hPanel, then change the address in the `.env` file (`APP_URL`) or run the setup again on a fresh install.
- Backups: in hPanel use **Backups** and **phpMyAdmin, Export** to save the database. Also download the `.env` file. It holds the key that protects your saved WooCommerce keys.
- To update later: upload the new Hostinger zip over the old files and extract it into `public_html` (the `.env` file and your data are not in the zip, so they stay). Database changes are applied automatically within five minutes by the cron job.
