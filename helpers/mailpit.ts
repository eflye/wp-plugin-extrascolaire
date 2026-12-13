/**
 * Lecture des e-mails de test via l'API Mailpit — jamais via l'UI/iframe
 * de prévisualisation. Partagé entre tests/parent-connu.spec.ts et
 * tests/supplier-order.spec.ts.
 */

import { MAILPIT_API } from './env';

export interface MailpitSummary {
  ID: string;
  Created: string;
  Subject: string;
}

export interface MailpitFull {
  Text: string;
  HTML: string;
  Subject: string;
}

/**
 * Supprime les messages déjà reçus par `toEmail` dont le sujet contient
 * `subjectContains`. À appeler avant une action dont l'e-mail part après
 * la réponse HTTP (lien de connexion, confirmation de demande : SAU-02,
 * psc_after_response()) : sans cela, findLatestMessage() peut rendre le
 * message d'un test précédent, arrivé avant celui qu'on attend.
 */
export async function clearMessages(toEmail: string, subjectContains: string): Promise<void> {
  const query = `to:${toEmail} subject:"${subjectContains}"`;
  const res = await fetch(`${MAILPIT_API}/search?${new URLSearchParams({ query })}`, { method: 'DELETE' });
  if (!res.ok) throw new Error(`Mailpit : suppression refusée (${res.status}) pour ${toEmail}.`);
}

export async function findLatestMessage(
  toEmail: string,
  subjectContains: string,
  timeoutMs = 10_000
): Promise<MailpitFull> {
  const query = `to:${toEmail} subject:"${subjectContains}"`;
  const deadline = Date.now() + timeoutMs;

  while (Date.now() < deadline) {
    const res = await fetch(`${MAILPIT_API}/search?${new URLSearchParams({ query, limit: '5' })}`);
    const data = (await res.json()) as { messages: MailpitSummary[] };
    if (data.messages.length > 0) {
      const latest = data.messages.reduce((a, b) => (a.Created > b.Created ? a : b));
      const full = await fetch(`${MAILPIT_API}/message/${latest.ID}`);
      return (await full.json()) as MailpitFull;
    }
    await new Promise((r) => setTimeout(r, 400));
  }
  throw new Error(`Mailpit : aucun message pour ${toEmail} contenant "${subjectContains}" sous ${timeoutMs}ms.`);
}
