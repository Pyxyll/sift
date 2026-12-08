export const DIRECT_DOWNLOAD_LIMIT = 50_000;

export type ExportDelivery = 'download' | 'email';

/** Large exports run in the background and arrive by email. Times are in UTC. */
export function deliveryFor(rowCount: number): ExportDelivery {
  return rowCount > DIRECT_DOWNLOAD_LIMIT ? 'email' : 'download';
}
