# Bybit candle collection

Run the migrations before starting the collectors. Install Node.js and the WebSocket client once per deployment:

```sh
php artisan migrate
cd resources/stream
npm ci
cd ../..
```

Run `php artisan prices:stream` as a long-running process. On a server, use a process supervisor to start it after boot and restart it after a failure. For example, a Supervisor configuration can run `php /path/to/bridge/artisan prices:stream` from the project directory with `autorestart=true` and an appropriate application user. On Windows, run the same command in a separate terminal while developing. Do not start this process from the per-minute cron job.

Run Laravel's scheduler separately, using `php artisan schedule:work` locally or the usual per-minute `php artisan schedule:run` cron entry on the server. It runs `prices:save` to reconcile closed candles and recover gaps after a disconnection. The stream subscribes to public Bybit linear k-lines and does not require an API key.

The charts refresh approximately every three seconds and load older candles from the database as the user scrolls. At midnight in Asia/Tehran, the scheduler removes candle records older than one month. The WebSocket worker must be running for live updates; restart it after deploying changes to its PHP service. The management panel can disable Bybit; doing so pauses both collectors. Disabled accounts are hidden from users while their credentials and history remain stored. The collector and reconciliation process currently support Bybit only.
