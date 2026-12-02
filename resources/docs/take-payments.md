---
title: Take payments
description: Connect Cashflows or DNA Payments so your site can take card payments, and switch on the credit card rules.
updated: 2026-12-02
---

Go to **Payments** in your settings and choose your provider. RaffleLabs works with **Cashflows** and **DNA Payments**, both of which accept prize competition businesses.

## Cashflows

1. In the Cashflows Portal, open **Configuration → API Data** and copy your **Configuration ID** and **API key**.
2. Paste them into **Payments** and choose **Live: take real payments** for the account.
3. Choose where customers pay: **On your site** (recommended) keeps them on your site, or use **Cashflows' payment page**.
4. Copy the **payment notifications** address shown on the page and ask Cashflows to send payment status notifications to it.

> **Important:** For the credit card rules, turn **Auto Capture** off in the Cashflows Portal (**Configuration → Payment Methods → Card**). We then check each card before the money is taken, so a refused credit card is never charged.

## DNA Payments

DNA Payments sends you a **Client ID**, **Client secret** and **Terminal ID** when your account is set up. Paste them into **Payments**. Customers pay in DNA's window on your site, and DNA sends each result to the address shown on the page.

## The credit card rules

**Follow the credit card rules in the prize draw code** is on by default. With it on:

- credit cards can't be used for competitions with instant wins, and
- each customer can spend up to the monthly credit card limit by credit card.

A refused card is cancelled before any money is taken, and the customer is asked to use a debit card. Leave it on if you've signed, or plan to sign, the [prize draw code](/docs/prize-draw-code/).

## Every order is checked

Orders are only completed after the payment is confirmed directly with your provider, never just from the customer's browser. Tickets are added to the draw at the same moment, so a customer can't get tickets they haven't paid for.
