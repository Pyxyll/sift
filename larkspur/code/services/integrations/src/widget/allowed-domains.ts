/** The booking widget only loads on domains the studio has allowed. */
export function isAllowed(origin: string, allowedDomains: string[]): boolean {
  const host = new URL(origin).hostname.toLowerCase();
  return allowedDomains.some((domain) => host === domain.toLowerCase());
}
