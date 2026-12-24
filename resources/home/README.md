# The house on the API home page

`house.js` draws the house with three.js, `main.js` connects it to the page, and `resources/views/home.blade.php` holds the text around it. The texts of the six rooms are in `lang/fr/home.php`.

## Change it

```bash
cd resources/home
npm ci --ignore-scripts
npm run build
```

The build writes `public/home/house.min.js`. Commit that file: production serves it as it is and needs no Node. Never edit it by hand.

## Why it is built this way

- **Its own `package.json`:** the API has no other front-end code. Three.js stays out of the main one, and PHP deployments don't install it.
- **Files kept in `public/home/`:** the page asks nothing from another site.
- **A still picture first:** `house.webp` shows before the script loads, and stays when the browser has no 3D. When the house changes, export a new one, or the page will jump from the old house to the new one.
- **Reduced motion:** nothing moves by itself for people who asked their system for less movement.
- **Drawing on demand:** the house is drawn only while something moves and it is on screen.
- **Montserrat** is under the SIL Open Font License, kept beside it.
