# Smart Ticket Iqub: deploy on Render

One Render web service (Laravel API + admin website + SMS sender) and one PostgreSQL database.
The `Dockerfile` builds the Vue admin site and the Laravel API together, so you deploy one thing.

**Not yet run end to end:** the Docker build, Laravel app and Vue build could not be run where this
package was prepared (no PHP 8.4, no internet). The database rules and all PHP/JS syntax were checked.
If the first deploy fails, open the Render **Logs**, copy the error and send it for a fix.

## 1. Make a key and put the project on GitHub

In the `api` folder on your computer (it has `vendor`, so this works there):

    php artisan key:generate --show

Copy the line that starts with `base64:`. Then, in this package's main folder:

    git init
    git add .
    git commit -m "Smart Ticket Iqub"

Create an empty **private** repository on GitHub and push to it (GitHub shows the commands).
The `.gitignore` keeps `.env`, `vendor` and `node_modules` out. Do not upload your own `.env`.

## 2. Create it on Render

1. render.com, **New**, **Blueprint**, connect GitHub, choose the repository.
2. Render reads `render.yaml` and asks for three values:
   - `APP_KEY`: the `base64:...` line from step 1
   - `ADMIN_PASSWORD`: a temporary password for the super admin (you change it at first login)
3. Click **Apply**. The first build takes about 10 to 15 minutes.

## 3. First login

Open the address Render gives you (`https://smart-ticket-iqub.onrender.com` or similar).
Log in as `superadmin` with your `ADMIN_PASSWORD`, set a new password, then create agent accounts
under **Accounts** and give each agent their username and temporary password.

## 4. SMS: set up from the admin panel

No SMS settings are kept in Render any more. Log in as `superadmin`, open **SMS settings**:

1. **Providers**: press **Configure** on your provider (AfroMessage, GeezSMS, SMS Ethiopia, Negarit,
   Hahu Cloud, Ethio telecom, or **Add other provider**). Enter the API key (or username and password),
   sender name, identifier and the API address and field names from that provider's documentation,
   switch **Enabled** on and **Save**.
2. Enter your own phone under **Send test** and press it. The reply from the provider is shown on the
   screen, so you can see exactly what is wrong. Only AfroMessage is pre-filled with an address that
   matches its public documentation; the GeezSMS preset is unverified, and the others are blank.
3. **Message templates**: edit the text of each SMS (sold, booked, reminder, cancelled, winner),
   insert placeholders such as `{buyer_name}` and `{ticket_number}`, and switch a message off if you
   do not want it sent.

If several providers are enabled, the one with the lowest priority number is tried first and the next
one is used only when the first one rejects the message. API keys are stored encrypted with your
`APP_KEY`, so **never change `APP_KEY`** after saving keys (you would have to enter them again).
A message is marked **sent** only when the provider confirms it. With no provider enabled, messages
are marked **failed** and the dashboard shows a red warning.

## Plans: what to know before real money

- **Free web service** sleeps when idle: the first visit is slow and queued SMS wait until it wakes.
  Use the **Starter** plan for agents who sell all day (change `plan: free` to `plan: starter` in `render.yaml`).
- **Free PostgreSQL** is time-limited on Render and then removed. Check Render's current terms and use a
  paid database for real ticket data. Turn on its backups.
- The SMS sender runs inside the web service. If you run more than one instance, move it to a separate
  Render background worker running `php artisan queue:work`.

## Changing it later

Push to GitHub and Render redeploys. Database changes run automatically at start-up (`migrate --force`).

## Local test with Docker (optional)

    docker build -t iqub .
    docker run -p 10000:10000 -e APP_KEY=base64:YOUR_KEY -e DB_URL=postgresql://user:pass@host.docker.internal:5432/iqub -e ADMIN_PASSWORD=Temp12345 iqub

## Licence

Confirm you hold the lottery permit your authority requires before selling real tickets.
