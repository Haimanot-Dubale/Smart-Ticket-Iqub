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

## 5. Announce winners publicly

After a draw is completed, open **Draw history** (or the lottery's ticket page) and press **Announce**:

- **Public results page**: a link anyone can open without logging in. Names and phones are partly hidden.
- **Copy message** and **Share on Telegram / Facebook / WhatsApp** buttons.
- **Download result picture** (1080x1350): post it on TikTok, Facebook, Instagram or as a Telegram story.
- **Post to the Telegram channel**: automatic when a draw completes. Every agent sets up their OWN bot and channel under
  **My customer page, My Telegram channel** (create a bot with @BotFather, add it as an admin of the channel,
  enter the token and the channel, press **Send test post**). Results of one agent never go to another agent's channel.
  The same channel also gets (agent's choice): a post when a new lottery opens, a **live ticket board** message that is edited
  automatically when tickets turn yellow (booked), red (paid) or green (released), and optionally one message per ticket change.

Facebook and TikTok cannot be posted to automatically without a verified business app, so those two are
manual: use the picture and the copied message. Links in SMS and Telegram posts use each agent's own customer page address (the one shown in **My customer page**, remembered when the agent opens or saves that page); setting `APP_URL` is optional.

## 6. Customers check their own ticket

Public page (no login): `https://YOUR-SITE/#/check`. The customer enters the reference from the SMS
(for example `K7QX2MAB-25`) and sees the lottery name, the organiser (agent) and round, their ticket and
whether it is paid. If the draw is completed it shows the winners and whether their ticket won; if not, it shows
the sales progress. The login page also has a **Check my ticket** link. The page is rate limited.

New installs put `Check: {check_link}` in the paid and booked SMS. If your SMS templates were saved earlier,
open **SMS settings, Message templates**, insert `{check_link}` where you want it, and save.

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

## Customer booking page (per agent)

Every agent has a **shop code** (for example `AG4821`, set when the account is created or changed in *My customer page*).
The public link is `https://YOUR-APP.onrender.com/#/a/AG4821`. It shows only that agent's active lotteries, ticket grid, results and winners.

1. Agent: open **My customer page**, add the Telebirr number and/or CBE account, then share the link (Telegram, WhatsApp, Facebook, TikTok, print).
2. Customer: opens the link, presses **ቲኬት ቁረጥ**, picks green tickets (up to 10), enters name and phone (+251 added automatically, 9 or 7 only).
3. The tickets turn yellow for everyone. The customer sees the Telebirr number and CBE account of the agent, the amount and a countdown.
4. Customer presses **I have paid** (optionally with the transaction number). The agent's bell rings and **Customer bookings** shows it.
5. Agent checks the money and presses **Accept**: tickets turn red and the customer gets the "paid" SMS. **Reject** frees the tickets.
6. Not paid in time: tickets are released automatically (a timer runs once a minute). After "I have paid" the agent gets 6 more hours.

Safety rules built in: a draw cannot be completed while customer bookings wait for a decision; one phone can hold at most 3 unpaid bookings;
payment details appear only after a booking is made; names and phones are masked on public pages; every public call is rate limited.
SMS templates **booked** (to customer) and **agentnew** (to agent) are OFF by default so nobody can make the system text strangers; switch them on in SMS settings.

## Customer page design

The customer page (`/#/a/CODE`) is a mobile-first storefront: a banner with the agent's logo and name, a big **ቲኬት ቁረጥ** button,
live numbers (active lotteries, tickets available, past winners), one advertisement card per active lottery (logo, first prize,
price, draw countdown, live available / booked / paid bar and a mini ticket board), "how it works", previous draws with winners,
booking lookup and share buttons. The ticket picker has a number search, a lucky pick button and an "available only" filter.

Logos: the agent adds a shop logo in **My customer page** and a logo for each lottery in the lottery form. Pictures are resized in the browser,
checked on the server (PNG, JPG or WebP only) and stored in the database, so they survive Render deploys.

## Ticket limit

A lottery can have up to **100,000 tickets** (was 5,000). Creating a very large lottery takes a few seconds. The agent ticket page and the customer page show tickets in pages, and untouched available tickets are not loaded from the server. Migration `2026_12_16_000002_raise_ticket_limit` raises the database limit.
