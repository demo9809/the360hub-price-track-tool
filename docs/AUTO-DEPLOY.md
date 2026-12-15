# Automatic deployment to Hostinger

After a one-time setup, every improvement that is merged into the `main` branch on GitHub is built and uploaded to your Hostinger site by itself. You do not upload zip files again. Your `.env` file, your database and your `storage` folder (logs) are never touched. Database changes are applied automatically within 5 minutes by the cron job.

This needs your Hostinger login details stored as **GitHub secrets**. Only you can enter them (GitHub keeps them hidden; nobody, including the assistant, can read them back).

## One-time setup (about 10 minutes)

1. **Find your SFTP details in hPanel.** Open **Websites, your site, Dashboard** and look for **SSH access** (or **Advanced, SSH Access**). Turn SSH on if it is off. Note the **host (IP address)**, the **port** (usually `65002`), the **username** and set or reset the **password**. (If your plan has no SSH, use **Files, FTP Accounts** instead and see "Using FTP" below.)

2. **Find the folder of your site.** In **File Manager**, open the folder that contains your site files (`public_html`) and read its path. On Hostinger it usually looks like `domains/alive-linen-boar-74.hostingersite.com/public_html`. That path is relative to your account's home folder.

3. **Add the secrets in GitHub.** Open the repository on GitHub, **Settings, Secrets and variables, Actions, New repository secret**. Add:

   | Name | Value |
   |---|---|
   | `HOSTINGER_HOST` | the host or IP from step 1 |
   | `HOSTINGER_USER` | the SSH username |
   | `HOSTINGER_PASSWORD` | the SSH password |
   | `HOSTINGER_DIR` | the folder from step 2 |
   | `HOSTINGER_PORT` | optional, only if it is not `65002` |

4. **Run it once.** On GitHub open the **Actions** tab, choose **Deploy to Hostinger**, press **Run workflow**. The first run uploads the libraries (several thousand small files) and can take 10 to 20 minutes. Later runs take a minute or two because only changed files are sent.

From then on it runs by itself whenever something is merged into `main`.

## Using FTP instead of SFTP

Add one more secret `HOSTINGER_PROTOCOL` with the value `ftp`, and use the FTP host, user and password from **Files, FTP Accounts**. The port defaults to 21. SFTP is preferred because it verifies the server.

## What it does and does not do

- It uploads the application code and the PHP libraries. It skips `.env`, `storage`, test files and Docker files.
- It never deletes files on the server. If a file is removed from the project, remove it by hand in the File Manager if you care.
- It does not run the first-time setup. Do the first installation with the Hostinger zip and `setup.php` as in [INSTALL-HOSTINGER.md](INSTALL-HOSTINGER.md). Auto deploy is for updates after that.
- If a run fails, the Actions tab shows the reason in plain text. The most common reasons are a wrong password, SSH turned off in hPanel, or a wrong `HOSTINGER_DIR`.

## Not verified

This workflow was written without access to your Hostinger account, so it has not been run against your server. The first run is the test. If it fails, copy the error text from the Actions tab and send it over.
