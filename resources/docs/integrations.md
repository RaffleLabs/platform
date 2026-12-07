---
title: Klaviyo, Mailchimp and webhooks
description: Keep your email marketing list in step with your customers, or send events to your own systems.
updated: 2026-12-07
---

Connect these in **Settings → Integrations**.

## Klaviyo

1. In Klaviyo, go to **Settings → API keys** and create a private key with full access to Lists, Profiles, Subscriptions and Events.
2. Copy the ID of the list you want customers in (in the list's settings).
3. Paste both and press **Connect**. We check they work, then add your customers.

Customers who opted in to marketing are subscribed. Everyone else is added as a profile but not subscribed. Each paid order is sent as a **Placed Order** event, so your Klaviyo flows can use it.

## Mailchimp

1. In Mailchimp, go to **Profile → Extras → API keys** and create a key.
2. Copy your audience ID from **Audience → Settings → Audience name and defaults**.
3. Paste both and press **Connect**.

Customers who opted in are subscribed to your audience.

## Keeping it right

When a customer opts out, takes a break or closes their account, they're unsubscribed straight away, as the [prize draw code](/docs/prize-draw-code/) expects. Everything is checked again every night.

## Webhooks

A webhook sends events from your site to an address of yours: Zapier, Make, your CRM or your own code. Choose the events (an order paid, a winner, a new account), and we POST each one as JSON.

Each request has an **X-RaffleLabs-Signature** header: `sha256=` followed by the HMAC-SHA256 of the request body, using the signing secret shown when you add the webhook. Check it to be sure the request came from us. If your address doesn't answer, we retry for about half an hour.
