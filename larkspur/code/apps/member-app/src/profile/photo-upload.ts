const MAX_BYTES = 8 * 1024 * 1024;

/** Resizes on the device before upload, so large phone photos don't time out. */
export async function preparePhoto(file: File): Promise<Blob> {
  if (file.size > MAX_BYTES * 4) throw new Error('Photo is too large');
  const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
  const scale = Math.min(1, 1024 / Math.max(bitmap.width, bitmap.height));
  const canvas = new OffscreenCanvas(Math.round(bitmap.width * scale), Math.round(bitmap.height * scale));
  canvas.getContext('2d')!.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
  return canvas.convertToBlob({ type: 'image/jpeg', quality: 0.85 });
}
