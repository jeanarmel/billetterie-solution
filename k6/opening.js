// Scénario « ouverture des ventes » (séance 7, BIL-703) : 200 requêtes/s imposées,
// ~80 % de consultations du détail, ~20 % d'achats, sur un concert de 500 places.
//   docker compose exec app php artisan db:seed --class=OpeningSaleSeeder --force   # affiche EVENT_ID et CATEGORY_ID
//   docker run --rm -i --network billetterie-solution_default -e BASE_URL=http://app:8080 \
//     -e EVENT_ID=… -e CATEGORY_ID=… -v "$PWD":/work -w /work grafana/k6 run k6/opening.js
// Après le test : select count(*) from tickets t join ticket_categories c on c.id = t.ticket_category_id where c.id = CATEGORY_ID;
import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

const BASE = __ENV.BASE_URL || 'http://localhost:8000';
const EVENT_ID = __ENV.EVENT_ID;
const CATEGORY_ID = Number(__ENV.CATEGORY_ID);
const FANS = Number(__ENV.FANS || 50);
const RUN = __ENV.RUN_ID || Date.now();
const RATE = Number(__ENV.RATE || 200);   // débit du pic ; plus haut pour chercher la limite

const sold = new Counter('achats_201');
const soldOut = new Counter('complet_409');
const serverErrors = new Counter('erreurs_5xx');

// Un concert complet renvoie 409 : réponse attendue, pas une erreur
http.setResponseCallback(http.expectedStatuses(200, 201, 409));

export const options = {
  scenarios: {
    ouverture: {
      executor: 'ramping-arrival-rate',
      startRate: 10,
      timeUnit: '1s',
      preAllocatedVUs: 100,
      maxVUs: Number(__ENV.MAX_VUS || 400),
      stages: [
        { duration: '20s', target: RATE },  // la foule arrive
        { duration: '1m', target: RATE },   // pic soutenu (200 requêtes/s par défaut)
        { duration: '10s', target: 0 },
      ],
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    'http_req_duration{name:achat}': ['p(95)<800'],
    'http_req_duration{name:détail}': ['p(95)<300'],
    erreurs_5xx: ['count==0'],
  },
};

// Chaque fan se connecte une fois ; les utilisateurs virtuels se partagent les jetons
export function setup() {
  const tokens = [];
  for (let n = 1; n <= FANS; n++) {
    const res = http.post(`${BASE}/api/v1/auth/tokens`,
      JSON.stringify({ email: `fan${n}@tickethub.test`, password: 'password', device_name: 'k6' }),
      { headers: { 'Content-Type': 'application/json' }, tags: { name: 'connexion' } });
    tokens.push(res.json('token'));
  }
  return { tokens };
}

export default function (data) {
  if (Math.random() < 0.8) {
    const res = http.get(`${BASE}/api/v1/events/${EVENT_ID}`, { tags: { name: 'détail' } });
    check(res, { 'détail 200': (r) => r.status === 200 });
    if (res.status >= 500) serverErrors.add(1);
    return;
  }

  const quantity = 1 + Math.floor(Math.random() * 2);
  const res = http.post(`${BASE}/api/v1/orders`,
    JSON.stringify({ ticket_category_id: CATEGORY_ID, quantity, holders: Array(quantity).fill('Fan') }),
    {
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        Authorization: `Bearer ${data.tokens[(__VU - 1) % data.tokens.length]}`,
        'Idempotency-Key': `opening-${RUN}-${__VU}-${__ITER}`,
      },
      tags: { name: 'achat' },
    });
  check(res, { 'achat 201 ou 409': (r) => r.status === 201 || r.status === 409 });
  if (res.status === 201) sold.add(quantity);
  if (res.status === 409) soldOut.add(1);
  if (res.status >= 500) serverErrors.add(1);
}
