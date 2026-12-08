const MAX_BYTES = 8 * 1024 * 1024;

export async function preparePhoto(file: File): Promise<Blob> {
  if (file.size > MAX_BYTES) throw new Error('Photo is too large');
  return file;
}
