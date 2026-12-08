import { log } from '../../../../shared/src/log';
import { HOUR } from '../../../../shared/src/time';
import { signatureHeader, type SigningSecret } from './sign';

export const RETRY_FOR = 24 * HOUR;

export interface Endpoint {
  id: string;
  studioId: string;
  url: string;
  secret: SigningSecret;
}

export async function deliver(endpoint: Endpoint, event: object, now: Date): Promise<boolean> {
  const body = JSON.stringify(event);
  const response = await fetch(endpoint.url, {
    method: 'POST',
    headers: { 'content-type': 'application/json', 'larkspur-signature': signatureHeader(body, endpoint.secret, now) },
    body,
  });

  if (!response.ok) {
    log.error('webhook.delivery_failed', { endpointId: endpoint.id, studioId: endpoint.studioId, status: response.status });
    return false;
  }
  return true;
}
