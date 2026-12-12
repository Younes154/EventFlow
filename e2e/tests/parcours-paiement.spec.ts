import { APIRequestContext, expect, Frame, Page, test } from '@playwright/test';

const MAILPIT_URL = process.env.MAILPIT_URL ?? 'http://localhost:8025';
// Comptes de démonstration créés par « app:seed ».
const MEMBER = { email: 'user@eventflow.test', password: 'password' };
const ADMIN = { email: 'admin@eventflow.test', password: 'password' };

test('un membre paie son inscription et reçoit son billet par mail', async ({ page, request }) => {
  // Un événement neuf à chaque passage : le test peut être rejoué sur une base qui a déjà servi.
  const title = `E2E ${Date.now()}`;
  await createPaidEvent(request, title);

  await test.step('connexion', async () => {
    await page.goto('/');
    await page.getByLabel('Email').fill(MEMBER.email);
    await page.getByLabel('Mot de passe').fill(MEMBER.password);
    await page.getByRole('button', { name: 'Se connecter' }).click();
  });

  const card = page
    .getByRole('listitem')
    .filter({ has: page.getByRole('heading', { name: title }) });

  await test.step('inscription', async () => {
    await card.getByRole('button', { name: "S'inscrire" }).click();
    await page.waitForURL(/^https:\/\/checkout\.stripe\.com\//);
  });

  await test.step('paiement avec la carte de test Stripe', () => payByTestCard(page));

  await test.step('inscription confirmée', async () => {
    await page.waitForURL(/\/events/);
    // La confirmation vient du webhook Stripe : on recharge la liste jusqu'à ce qu'elle arrive.
    await expect(async () => {
      await page.reload();
      await expect(card.getByText('Inscrit', { exact: true })).toBeVisible({ timeout: 5_000 });
    }, 'le webhook Stripe n’a pas confirmé le paiement (relais « stripe listen » démarré ?)').toPass({
      timeout: 60_000,
    });
  });

  await test.step('mail reçu avec le billet en PDF', () => expectTicketMail(request, title));
});

/** L'admin crée l'événement payant par l'API : ce n'est pas le parcours testé. */
async function createPaidEvent(request: APIRequestContext, title: string): Promise<void> {
  const login = await request.post('/api/login', { data: ADMIN });
  expect(login.ok(), `connexion admin : ${login.status()}`).toBeTruthy();
  const { token } = await login.json();

  const created = await request.post('/api/events', {
    headers: { Authorization: `Bearer ${token}`, 'Content-Type': 'application/ld+json' },
    data: {
      title,
      location: 'Salle de test',
      capacity: 5,
      price: 500,
      startsAt: new Date(Date.now() + 30 * 24 * 3600 * 1000).toISOString(),
    },
  });
  expect(created.status(), await created.text()).toBe(201);
}

/** La page de paiement appartient à Stripe : si elle change, c'est ici qu'il faut corriger. */
async function payByTestCard(page: Page): Promise<void> {
  const form = await stripeForm(page);
  await form.getByRole('textbox', { name: 'Numéro de carte' }).fill('4242424242424242');
  await form.getByRole('textbox', { name: "Date d'expiration" }).fill('12 / 34');
  await form.getByRole('textbox', { name: 'Code de sécurité' }).fill('123');
  await form.getByRole('textbox', { name: 'Nom du titulaire' }).fill('Membre de test');

  // Le formulaire change selon le pays du navigateur (la CI tourne aux États-Unis) : Stripe peut demander
  // un code postal, et un téléphone si « Enregistrer mes informations » est coché. On évite les deux.
  const country = form.getByRole('combobox', { name: 'Pays', exact: true });
  if (await country.isVisible()) {
    await country.selectOption('FR');
  }
  const saveCard = form.getByRole('checkbox', { name: 'Enregistrer mes informations' });
  if (await saveCard.isVisible()) {
    await saveCard.uncheck();
  }

  await form.getByRole('button', { name: 'Payer', exact: true }).click();
}

/** Stripe range le formulaire dans un cadre (iframe) dont l'adresse change : on le reconnaît à son contenu. */
async function stripeForm(page: Page): Promise<Frame> {
  let form: Frame | undefined;
  await expect
    .poll(
      async () => {
        for (const frame of page.frames()) {
          const number = frame.getByRole('textbox', { name: 'Numéro de carte' });
          // Un cadre peut disparaître pendant le chargement de la page : on l'ignore.
          if (await number.isVisible().catch(() => false)) {
            form = frame;
          }
        }
        return form !== undefined;
      },
      { message: 'le formulaire de carte de Stripe est introuvable', timeout: 45_000 },
    )
    .toBe(true);
  return form!;
}

/** Le billet part en asynchrone (RabbitMQ) : on interroge Mailpit jusqu'à ce que le mail arrive. */
async function expectTicketMail(request: APIRequestContext, title: string): Promise<void> {
  let messageId = '';
  await expect
    .poll(
      async () => {
        const search = await request.get(`${MAILPIT_URL}/api/v1/search`, {
          params: { query: `to:${MEMBER.email} subject:"${title}"` },
        });
        const { messages } = await search.json();
        messageId = messages[0]?.ID ?? '';
        return messages.length;
      },
      { message: 'le mail du billet n’est pas arrivé dans Mailpit', timeout: 60_000 },
    )
    .toBe(1);

  const message = await (await request.get(`${MAILPIT_URL}/api/v1/message/${messageId}`)).json();
  expect(message.Subject).toBe(`Votre billet : ${title}`);
  expect(message.Attachments).toEqual([
    expect.objectContaining({ FileName: 'billet.pdf', ContentType: 'application/pdf' }),
  ]);

  const part = message.Attachments[0].PartID;
  const pdf = await request.get(`${MAILPIT_URL}/api/v1/message/${messageId}/part/${part}`);
  expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');
}
