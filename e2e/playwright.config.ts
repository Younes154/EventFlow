import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: './tests',
  // Un parcours complet passe par Stripe et par la file des billets : on lui laisse du temps.
  timeout: 120_000,
  expect: { timeout: 30_000 },
  use: {
    // Doit être la même adresse que FRONT_URL dans l'API : c'est là que Stripe renvoie après le paiement.
    baseURL: process.env.FRONT_URL ?? 'http://localhost:4200',
    locale: 'fr-FR',
    // En cas d'échec, on garde une image de l'écran. Pas de trace : elle contiendrait le jeton de connexion.
    screenshot: 'only-on-failure',
  },
});
