# PoolPay: M-Pesa pool table system

Retrofit controller for any table (QuePay style) plus SIM connectivity, tamper
alerts, remote lock and Till/Paybill support (Neema Tech style).

    Player --pays--> M-Pesa --callback--> PHP + PostgreSQL <--HTTPS poll-- ESP32 --> solenoid
                                              |
                                        Owner dashboard

## 1. Server (Ubuntu, PHP 8.1+, PostgreSQL)

    sudo apt install nginx php-fpm php-pgsql php-curl postgresql
    sudo -u postgres createuser -P poolpay
    sudo -u postgres createdb -O poolpay poolpay
    psql -h 127.0.0.1 -U poolpay -d poolpay -f sql/schema.sql
    cp .env.example .env      # fill it in; chmod so only the web user can read it

Point the web root at `public/` only, and enable HTTPS (certbot). Then:

    php bin/register_urls.php

Open the site, sign in, add table `T1` and copy its device key.

## 2. M-Pesa

- Test with sandbox keys from developer.safaricom.co.ke first.
- Going live needs your own Paybill or Till with Daraja "Go Live" approval.
- Paybill: players enter the table code as the account number. One Paybill serves all tables.
- Till: there is no account number. Either use one Till per table (enter it on the
  dashboard) or have players scan a QR code of `https://your-site/pay.php?t=T1`.
- The validation URL (rejects wrong codes before money moves) works only after Safaricom
  enables external validation on your shortcode. Without it, unmatched payments show on
  the dashboard for you to assign or refund.
- Bank paybills are NOT supported: the bank receives the notification, so each bank
  needs its own integration.
- Money left over after whole games (e.g. KSh 30 at KSh 20) is not carried over.

## 3. Hardware (per table)

| Part | Notes |
|---|---|
| ESP32 DevKit | controller |
| 12 V solenoid | pulls the ball-release latch; size it to your table |
| Logic-level MOSFET module (or relay) | with a flyback diode across the solenoid |
| 0.96" SSD1306 OLED (I2C) | price and games left |
| Push button, microswitch, buzzer | release, tamper, feedback |
| 12 V supply with battery backup, 5 V buck (3 A) | |
| A7670 or SIM7600 modem (optional) | only for SIM mode; needs its own 2 A capable feed |

Wiring: solenoid driver GPIO26, button GPIO27, tamper GPIO33, buzzer GPIO25,
OLED SDA 21 / SCL 22, modem TX to GPIO16 and RX to GPIO17. All grounds common.
Add a 10k pull-down on GPIO26 so the solenoid stays off during boot.
Keep a mechanical key release for when the network or power is down.

## 4. Firmware (Arduino IDE)

Install the ESP32 board package and these libraries: Adafruit SSD1306, Adafruit GFX,
ArduinoHttpClient, ArduinoJson 7, TinyGSM, SSLClient (by govorox).
Edit `config.h` (network, server, table code, device key, root certificate), then upload.

## 5. Tests

`tests/run.sh` simulates payments and the device against an empty test database.
It covers the server only, not Daraja itself or the hardware.

## Behaviour

- Each receipt is credited once; a button press retried after a network drop is charged once.
- No network: paid games stay on the server until the table reconnects.
- A power cut in the instant of release can use up a game; add a free one from the dashboard.
- Check your county's licensing requirements for pool tables.
