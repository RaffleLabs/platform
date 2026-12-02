---
title: How draws work
description: How Verity, our draw engine, makes every draw fair and checkable by anyone, before and after it happens.
updated: 2026-12-02
---

Every competition on RaffleLabs is drawn by **Verity**, our draw engine. It's built so that nobody, including you and us, can choose or change a winner, and so anyone can check that.

## Before any ticket sells

When you publish, Verity:

1. records the competition's terms (price, tickets, timing and prizes) so they can't change,
2. makes a secret seed and publishes a **commitment** to it, a fingerprint that proves the seed later without revealing it now,
3. commits to a future round of **drand**, a public random number published by an independent network. Nobody can know it in advance.

If the competition has instant wins, the winning numbers are fixed at this point too.

## When entries close

Entries are sealed. When the committed drand round is published, Verity combines it with the seed to pick the winning tickets. The result can't be predicted or influenced by anyone.

## After the draw

Each competition has a public **verification page** showing the commitment, the drand round and the result. Anyone can re-run the draw from those numbers and get the same winner.

## Free entries count the same

Postal entries go into the same draw as paid tickets, with exactly the same chance.

> **Tip:** Link to your verification pages in your posts. Showing players they can check every draw builds trust.
