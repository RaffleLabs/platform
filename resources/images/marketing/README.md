# Marketing images

Put original photos and screenshots here (JPEG, PNG or WebP, as large as you have), then run:

    php artisan marketing:images

They're resized to 480, 960 and 1600 px wide (never upscaled) and saved as WebP and JPEG, plus AVIF where the
server's PHP supports it, in `public/images/m`, with a manifest. Use them in a page with:

    <x-mk.img name="guides/claw-machine" alt="Describe what the picture shows" />

Folders become part of the name. Portfolio screenshots go in `portfolio/{slug}.jpg` (for example
`portfolio/vaultnine.jpg`) and appear on the portfolio and case-study pages automatically.

Every image needs real alt text that says what it shows. Don't use photos you don't have the rights to.
