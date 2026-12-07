// Preuve d'absence de survente (BIL-406) : 50 achats simultanés dans une catégorie de 10 places.
// Attendu : exactement 10 réponses 201, 40 réponses 409, et 10 billets en base.
import http from 'k6/http';
import { check } from 'k6';
import { Counter } from 'k6/metrics';

export const options = { vus: 50, iterations: 50 };

// Identifiant d'exécution : sans lui, relancer le test rejoue les clés du run précédent (422)
const RUN = __ENV.RUN_ID || `${Date.now()}`;

const created = new Counter('achats_201');
const conflicts = new Counter('complet_409');
const others = new Counter('autres_statuts');
http.setResponseCallback(http.expectedStatuses(201, 409));

export default function () {
  const res = http.post(`${__ENV.BASE_URL}/api/v1/orders`,
    JSON.stringify({ ticket_category_id: Number(__ENV.CATEGORY_ID), quantity: 1, holders: ['Test'] }),
    { headers: {
        'Content-Type': 'application/json',
        Authorization: `Bearer ${__ENV.TOKEN}`,
        'Idempotency-Key': `oversell-${RUN}-${__VU}-${__ITER}`,
    } });

  if (res.status === 201) created.add(1);
  if (res.status === 409) conflicts.add(1);
  if (res.status !== 201 && res.status !== 409) {
    others.add(1, { status: String(res.status) });
    console.warn(`statut ${res.status} : ${res.body.substring(0, 160)}`);
  }
  check(res, { '201 ou 409': (r) => r.status === 201 || r.status === 409 });
}
