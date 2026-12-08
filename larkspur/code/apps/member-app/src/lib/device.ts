/** iOS major version from the user agent, or null on other platforms. */
export function iosVersion(userAgent: string = navigator.userAgent): number | null {
  const match = userAgent.match(/OS (\d+)_\d+(?:_\d+)? like Mac OS X/);
  return match ? Number(match[1]) : null;
}

/** Safari before iOS 17 handles nested scrolling inside fixed elements badly. */
export function isLegacySafari(userAgent?: string): boolean {
  const version = iosVersion(userAgent);
  return version !== null && version < 17;
}
