# TUA Research Repository: Local Setup and Test Guide

This guide sets up the system on one Windows computer from scratch, then walks through **one full submission**: a student submits a study, the adviser endorses it, the coordinator reviews the similarity result, and the URDC approves and publishes it.

Plan for about 45 minutes the first time, mostly downloads. Each later start takes one command.

> **Sample data only.** The database is filled with 1,419 made-up studies and demo accounts. None of it is real TUA data, and the demo passwords are for this local copy only.

---

## Contents

1. [What you need to install](#1-what-you-need-to-install)
2. [Get the project folder](#2-get-the-project-folder)
3. [Set up the web app](#3-set-up-the-web-app)
4. [Set up the database](#4-set-up-the-database)
5. [Set up the analytics service (Python)](#5-set-up-the-analytics-service-python)
6. [Start everything](#6-start-everything)
7. [Demo accounts](#7-demo-accounts)
8. [Check that it works](#8-check-that-it-works)
9. [Walkthrough: one submission from start to publish](#9-walkthrough-one-submission-from-start-to-publish)
10. [Troubleshooting](#10-troubleshooting)
11. [Starting over](#11-starting-over)

---

## 1. What you need to install

| Software | Version | Where to get it | Notes |
|---|---|---|---|
| XAMPP | PHP 8.2 or newer | apachefriends.org | Gives PHP and MySQL (MariaDB). Only **MySQL** needs to run; Apache is not used |
| Composer | 2.x | getcomposer.org | During install, point it to `C:\xampp\php\php.exe` |
| Node.js | 20 or newer (LTS) | nodejs.org | Includes npm |
| Python | **3.11** | python.org | Tick "Add python.exe to PATH". 3.12 or newer may not work with the analytics libraries |
| Git (optional) | any | git-scm.com | Only if you get the project from GitHub |

**Turn on two PHP extensions in XAMPP** (needed for Excel import and export):
1. Open `C:\xampp\php\php.ini` in Notepad.
2. Find `;extension=gd` and `;extension=zip`, and remove the `;` at the start of each line.
3. Save the file.

**Check the installs.** Open a new Command Prompt or PowerShell window and run:

```
php -v
composer -V
node -v
py -3.11 --version
```

Each should print a version number. If `php` is not found, add `C:\xampp\php` to the Windows PATH, then open a new window.

---

## 2. Get the project folder

Use **one** of these.

**A. From GitHub (recommended)**
```
git clone https://github.com/mareli09/projectResearchRepo.git
cd projectResearchRepo
```
Ask the owner to add your GitHub account if the repository is private.

**B. From the zip file (for example from Google Drive)**

Unzip `tua-research-repository.zip`, for example into `C:\Projects`. You get a folder named `projectresearchrepo`. The zip was made from the saved project files only (`git archive`), so everything in the list below is already left out. Continue with step 3.

**C. From a shared or copied folder**

The person sharing should leave out these folders and files. Some are large, one holds secret keys, and some only work on the computer that made them:

| Leave out | Why |
|---|---|
| `.env` | Holds that computer's secret keys. You make your own in step 3 |
| `vendor/`, `node_modules/` | Large; reinstalled in step 3 |
| `analytics/.venv/`, `analytics/models/` | Only works on the computer that made it; rebuilt in step 5 |
| `storage/logs/`, `storage/app/research/`, `storage/app/backups/` | Logs, uploaded files and backups from the other computer |
| `demo-uploads/`, `test-results/`, `tests/Browser/.fixtures/` | Test files |
| `public/hot`, `public/build/` | `hot` exists only while the sharer runs `composer dev` and makes every page load without its design on another computer; `build` is remade in step 6 |

Put the folder somewhere simple, for example `C:\Projects\projectResearchRepo`. All commands below are run **inside that folder**.

---

## 3. Set up the web app

In the project folder:

```
composer install
npm install
copy .env.example .env
php artisan key:generate
```

Now open `.env` in Notepad and change these lines:

```
APP_URL=http://127.0.0.1:8000
ANALYTICS_HMAC_SECRET=paste-a-random-value-here
```

For `ANALYTICS_HMAC_SECRET`, make a random value with this command and paste its output:

```
php -r "echo bin2hex(random_bytes(32));"
```

Leave everything else as it is. In particular:
- `MAIL_MAILER=log`: emails are **not sent**. They are written to `storage/logs/laravel.log`, so you can read activation links and notices there.
- `LLM_ENABLED=false`: the "Suggest from title and abstract" button uses the built-in fallback (top terms). No API key is needed.
  To use real LLM suggestions instead, see "Turning on the LLM (optional)" below.
- `DB_USERNAME=root` and `DB_PASSWORD=` (empty) match a fresh XAMPP.

### Turning on the LLM (optional)

The System administrator sets the OpenAI API key **inside the system**. Nobody needs to open `.env`.

1. Sign in as **paolo.reyes@tua.edu.ph** (System administrator).
2. Open **System settings** and scroll to **LLM suggestions**.
3. Under **API key**, paste the key (it starts with `sk-`), type your own password, and click **Save key**.
4. In the same panel, tick **Use the LLM for metadata and theme-label suggestions**, check the **Model** (default `gpt-4o-mini`), and click **Save LLM settings**.
5. Open **Services and security**. The LLM panel should say **Turned on**. Click **Test connection** (it sends a fixed sample text, not repository data).

How the key is protected:
- It is stored **encrypted** in the database with the app's `APP_KEY`. After saving, the page shows only its last 4 characters. It is never sent to the browser and never written to the activity log; the log records only who saved or removed it.
- Saving or removing it needs the administrator's password. Only the System administrator role can see this form.
- If the key is wrong or OpenAI does not answer within 8 seconds, users see "Suggestions unavailable, showing top terms" and the app keeps working.
- Only the title, abstract, keywords and cluster terms go to OpenAI.
- The saved key is in the database, so it is **not** in the shared folder unless you also share a database export. If the `APP_KEY` in `.env` changes, the saved key can no longer be read; the page says so, and you paste it again.
- Before real use at TUA, the Data Privacy Officer must approve the service. Enter the approval date in the same panel.

A key in `.env` (`LLM_ENABLED=true`, `LLM_API_KEY=sk-...`) still works for developers. A key saved in System settings takes its place.

---

## 4. Set up the database

1. Open the **XAMPP Control Panel** and click **Start** next to **MySQL**.
2. Create the two databases (the app's, and a separate one for the automated tests):

```
C:\xampp\mysql\bin\mysql -uroot -e "CREATE DATABASE tua_repository CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; CREATE DATABASE tua_repository_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

3. Create the tables and fill them with the sample data:

```
php artisan migrate:fresh --seed
```

This takes 1 to 3 minutes. It creates every table, the colleges, programs, clusters, SDGs, the five demo accounts, 1,419 sample studies and some sample submissions.

To check: open phpMyAdmin (http://localhost/phpmyadmin, needs Apache started) or run:

```
C:\xampp\mysql\bin\mysql -uroot tua_repository -e "SELECT COUNT(*) FROM research_records; SELECT email FROM users LIMIT 5;"
```

You should see 1419 and the demo emails.

---

## 5. Set up the analytics service (Python)

This small Python program does the TF-IDF similarity screening and the K-Means clustering. Run these in the project folder, one at a time:

```
cd analytics
py -3.11 -m venv .venv
.venv\Scripts\python -m pip install -r requirements-dev.txt
.venv\Scripts\python -c "import nltk; [nltk.download(p, download_dir='nltk_data') for p in ('stopwords','wordnet','omw-1.4')]"
cd ..
```

The pip step downloads scikit-learn and the other libraries (a few minutes).

You do not need to set the secret here. The app passes its own `ANALYTICS_HMAC_SECRET` to the service when it starts it.

---

## 6. Start everything

**First time only**, build the front-end files once:

```
npm run build
```

**Every time** you want to use the system, start MySQL in XAMPP, then run in the project folder:

```
composer dev
```

This one command starts six things side by side, each with its own color in the window:

| Name | What it is |
|---|---|
| server | The website, at http://127.0.0.1:8000 |
| queue | Sends emails and runs the similarity screening |
| long | Runs clustering and backups |
| logs | Shows the app log |
| vite | Serves the CSS and JavaScript |
| analytics | The Python service, at 127.0.0.1:8001 |

**Keep this window open.** Closing it stops the system.

**First time only**, while `composer dev` is running, open a **second** window in the project folder and build the similarity index from the 1,419 studies:

```
php artisan repository:index
```

It should say "Indexed 1419 records". Screening needs this index.

Now open **http://127.0.0.1:8000** in Chrome or Edge.

---

## 7. Demo accounts

Every demo account has the password **`Password123`**.

| Role | Name | Email | What this account does in the walkthrough |
|---|---|---|---|
| Student | Jasmine Villanueva | `jasmine.villanueva@tua.edu.ph` | Submits the study (CEIS, BS Information Technology) |
| Faculty adviser | Prof. Ramon Castillo | `ramon.castillo@tua.edu.ph` | Endorses it |
| Research coordinator | Dr. Liza Ferrer | `liza.ferrer@tua.edu.ph` | Reviews the similarity result (Cluster 1: Business and Technology, which covers IBAM and CEIS) |
| URDC administrator | Dr. Teresa Manalo | `urdc.admin@tua.edu.ph` | Approves and publishes |
| System administrator | Engr. Paolo Reyes | `paolo.reyes@tua.edu.ph` | Users, settings, backups, system health |

The seeding also adds more sample students and advisers (for example `enzo.navarro@tua.edu.ph` and `evelyn.sarmiento@tua.edu.ph`), with the same password.

**Tip:** to switch quickly between accounts, sign out from the account menu (top right), or use a second browser or a private window for the next person.

---

## 8. Check that it works

Tick each one:

- [ ] http://127.0.0.1:8000 shows the green landing page with "Latest approved studies".
- [ ] **Browse the catalog** lists studies without signing in.
- [ ] **Sign in** as the student works and opens the student home page.
- [ ] Searching for `flood` in the top bar returns studies.
- [ ] Opening any study shows **Related studies** at the bottom. If they appear, the analytics service is running.
- [ ] Sign in as `urdc.admin@tua.edu.ph` and open **Analytics dashboard**: the charts appear.
- [ ] Sign in as `paolo.reyes@tua.edu.ph` and open **System health**: the analytics service shows as running.

If one fails, see [Troubleshooting](#10-troubleshooting).

---

## 9. Walkthrough: one submission from start to publish

This follows one study through the four steps of the workflow:

```
Student submits ──► Adviser endorses ──► Coordinator reviews similarity ──► URDC approves and publishes
```

### Before you start: make the five files

Every submission needs five files, and the system **refuses any file it has already stored** (each file's SHA-256 fingerprint is checked). So make a new set for each test submission:

```
php artisan demo:files
```

It prints a folder such as `demo-uploads/2026-12-01_095322` that holds:

| File | Goes in the slot |
|---|---|
| `1-abstract.docx` | Abstract (URDC format) |
| `2-full-paper.pdf` | Full paper |
| `3-imrad.pdf` | IMRAD version |
| `4-transfer-of-ownership.pdf` | Signed Transfer of Ownership Agreement |
| `5-references.docx` | List of references |

You can also use your own real Word and PDF files.

### Step 1: The student submits

1. Sign in as **`jasmine.villanueva@tua.edu.ph`** / `Password123`.
2. In the left menu, open **Submit a study**.
3. Fill in the form. You can use this example:

| Field | Example |
|---|---|
| Title | `Mobile Attendance Tracking Using QR Codes for Campus Events` |
| Abstract | `This study develops a mobile attendance system for university events. Students scan a QR code at the venue, and organizers see attendance in real time. The system was tested with 120 students in three campus events. Results show faster check-in and fewer manual errors than paper sign-in sheets.` |
| Research type | Capstone project |
| Program | BS Information Technology |
| Adviser | **Prof. Ramon Castillo** (must be this adviser for the walkthrough) |
| Year | 2026 |
| Authors | `Jasmine Villanueva` (one name per line) |

4. Optional: click **✦ Suggest from title and abstract**. Because the LLM is switched off, it says the service is unavailable and shows the top terms of your text instead. Click **Accept** on 3 to 5 of them. **Nothing is added until you click.**
5. Under **Keywords**, make sure there are 3 to 5 keywords separated by commas, for example `qr code, attendance, mobile application`.
6. Under **Sustainable Development Goals**, tick one or two, for example **SDG 4** and **SDG 9**.
7. Under **Required files**, attach the five files from `demo-uploads`.
8. Click **Submit for adviser endorsement**.

**What to check:**
- A progress bar shows while the files upload, then the **Submission status** page opens with a number such as `SUB-0143`. **Write the number down.**
- The stepper shows step 1, Submitted.
- After a few seconds (refresh the page), **Similarity screening result** shows the top 5 most similar studies with their scores and a flag: *Original*, *Similar, needs review* or *Probable duplicate*.

**Try the safety checks (optional):**
- Submit again with the **same** files: the system stops it and names the study that already has that file.
- Leave out a keyword so there are only 2: the form refuses and says why, next to the field.

### Step 2: The adviser endorses

1. Sign out. Sign in as **`ramon.castillo@tua.edu.ph`** / `Password123`.
2. The bell at the top shows a new notification. Open **Endorsement queue** in the left menu.
3. Find your study by its title and click it.
4. Read the abstract, the files and the screening result.
5. Under **Your decision**, optionally type a comment, then click **Endorse**.

**What to check:** the submission leaves the queue. In `storage/logs/laravel.log`, an email to the student says it was endorsed.

> To test a return instead: click **Return with reason**. A comment is required. The student then sees the reason on **Submission status** and can upload corrected files with **Resubmit to my adviser**.

### Step 3: The coordinator reviews the similarity

1. Sign out. Sign in as **`liza.ferrer@tua.edu.ph`** / `Password123`.
2. Open **Review queue**. Find your submission and click **Review**.
3. The **Similarity review** page shows your study beside its closest match, with the shared terms highlighted, and the top 5 matches with their scores.
4. Under **Your decision**, choose **Original enough, send to URDC**.
5. Type a reason if asked. A reason is required except when clearing an original.
6. Click **Record decision**.

**Important:** the system **never rejects a study by itself**, however high the score. Only the coordinator decides. The decision is also saved as labeled data for measuring screening accuracy (AI performance page).

### Step 4: The URDC approves and publishes

1. Sign out. Sign in as **`urdc.admin@tua.edu.ph`** / `Password123`.
2. Open **Approve and publish**. Your submission is in the list.
3. Click **Approve and publish**. (Return and Reject need a reason.)

**What to check:** the study moves to **Recently published**.

### Step 5: Confirm the result

1. **Student view:** sign in as the student again and open **Submission status**. All four steps are done, and the **History** lists each person, the time and any comments.
2. **Search:** search for `QR attendance`. Your study appears. Open it to see its keywords, SDGs and Related studies.
3. **Public catalog:** sign out and open **Browse the catalog**. Your study's title and abstract are visible to guests, but not its files.
4. **Activity log:** sign in as `urdc.admin@tua.edu.ph` and open **Activity log**. Filter by event `submit`, `endorsed`, `reviewed` or `published` to see each step with the user, time and IP address.
5. **Emails:** open `storage/logs/laravel.log` and search for your `SUB-` number. Each step sent an email (written to the log, because sending is off locally).

That is one complete transaction.

---

## 10. Troubleshooting

| What you see | Cause and fix |
|---|---|
| **"You are offline"** page | The app is not running. Start MySQL in XAMPP, run `composer dev`, then click **Try again**. (This page comes from the installable-app feature; it appears whenever the server cannot be reached.) |
| `SQLSTATE[HY000] [2002]` or "Connection refused" | MySQL is not started in XAMPP |
| "Unknown database 'tua_repository'" | Do step 4.2 (create the databases) |
| "The analytics virtual environment is missing" | Do step 5 |
| Screening stays at "Similarity screening is queued" | The queue or analytics service is not running (check the `composer dev` window), or the index was never built: run `php artisan repository:index` |
| No Related studies on a study page | Same as above: the analytics service or the index |
| Pages have no design (plain text, Times New Roman font) | 1. Run only `composer dev`. Do not also run `php artisan serve`: `composer dev` already starts it.<br>2. If you stopped `composer dev`, delete the file `public\hot` (it tells pages to load styles from the stopped Vite server), or run `npm run build`.<br>3. Press Ctrl+F5 to reload without the browser cache. |
| Excel import or export fails | Turn on `extension=gd` and `extension=zip` in `C:\xampp\php\php.ini` (step 1), then restart `composer dev` |
| `py -3.11` not found | Install Python 3.11 from python.org |
| Port 8000 already in use | Another program uses it. Close it, or stop the older `composer dev` window |
| "This exact file is already stored for …" | Expected: the file was used before. Make a new set with `php artisan demo:files` |
| Forgot which emails were sent | Open `storage/logs/laravel.log` and search for the address |

**Automated checks (optional, for a deeper check):**

```
composer test
```

Runs about 370 automated tests against the `tua_repository_test` database. All should pass.

---

## 11. Starting over

To erase everything and load fresh sample data:

```
php artisan migrate:fresh --seed
php artisan repository:index
```

**This deletes every account, submission and upload in the local database.** It never touches anything outside this computer.
