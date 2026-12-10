DAKRISH SOLUTIONS - COMPLETE cPANEL PHP PACKAGE

IMPORTANT
This package is for normal cPanel shared hosting. It does not require Node.js hosting.

PACKAGE CONTENTS
- public_html/       Upload these files into cPanel public_html
- HOME/              Upload dakrish-config.php one level above public_html
- DATABASE/          Import schema.sql in phpMyAdmin

DEPLOYMENT STEPS

1. cPanel -> MySQL Databases
   - Create a database, for example: dakrish
   - Create a database user and strong password
   - Add the user to the database with ALL PRIVILEGES
   - Note the real cPanel-prefixed names, for example cpuser_dakrish

2. cPanel -> phpMyAdmin
   - Select the new database
   - Import DATABASE/schema.sql
   - This creates jobs, job_applications, and submission_log tables.

3. Edit HOME/dakrish-config.php before uploading it
   Replace:
   - CPANELUSER_dakrish with the exact database name
   - CPANELUSER_dakrishuser with the exact database username
   - CHANGE_ME with the database password
   - CHANGE_ME_STRONG_PASSWORD with a private admin password
   - CHANGE_ME_LONG_RANDOM_TEXT with a long random secret
   Keep contact_to and mail_from as real mailboxes created in cPanel Email Accounts.

4. cPanel -> File Manager -> your account HOME folder
   Upload HOME/dakrish-config.php one level ABOVE public_html.
   Do NOT put this file inside public_html.

5. cPanel -> File Manager -> public_html
   Upload everything INSIDE the package's public_html folder.
   Enable "Show Hidden Files" and ensure .htaccess is uploaded.
   Replace old website files only after taking a backup. Disconnecting the old site is not deletion; rename its old folder or keep a backup first.

6. Resume storage
   The API creates a private dakrish-resumes folder above public_html automatically. Do not move it into public_html.

7. Test these URLs:
   https://dakrishsolutions.com/api/health
   Expected: {"status":"ok"}
   Then test:
   https://dakrishsolutions.com/careers
   https://dakrishsolutions.com/contact
   https://dakrishsolutions.com/careers-admin

8. Admin
   Open /careers-admin and use the admin_password from dakrish-config.php.
   Add or edit jobs there. Applications are stored in job_applications.

EMAIL NOTE
This PHP version uses PHP mail() through cPanel. Create the mail_from address in cPanel first. If mail is not delivered, configure the domain's SPF/DKIM records in GoDaddy DNS and check cPanel Email Deliverability. The forms still save applications in MySQL even if notification email fails.

SECURITY
- Never share dakrish-config.php or its passwords.
- Do not upload schema.sql or dakrish-config.php inside public_html.
- Change the sample passwords before going live.
