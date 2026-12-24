# Fix guide: Network

The Network stage is the time between the browser sending the request and PHP starting, and the way back: the connection, the web server, and waiting for a free PHP worker. It is shown when it is 5% of the wait or more.

## Confirm

- On your own machine it should be close to zero.
- On a remote server it is mostly the distance to the server.

## On a local machine

A large number means requests wait for a free PHP worker.

- `php artisan serve` handles one request at a time by default. Set `PHP_CLI_SERVER_WORKERS=4` in `.env`, or use a real local server (Herd, Valet, Sail, nginx with PHP-FPM).
- A page that fires several Livewire requests at once (lazy widgets, lazy tables) queues them behind each other on one worker.

## On a server

- Measure from the same network as your users before you change anything.
- Too few PHP-FPM workers (`pm.max_children`) for the traffic: requests wait in the queue. Check the PHP-FPM status page or log for "max children reached".
- TLS and connection set-up are paid once per connection. HTTP/2 or HTTP/3 keeps the connection open.

## Do not

- Do not optimise code for this stage. It is infrastructure.
