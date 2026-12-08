import { log } from './log';

/** Product events, counted on the metrics dashboard. */
export const events = {
  emit(name: string, fields: Record<string, unknown> = {}): void {
    log.info(`event.${name}`, fields);
  },
};
