import type { Product, ProductVariant } from './contracts';

export function selectedVariant(product: Product, colour: number | null | undefined, size: number | null | undefined): ProductVariant | null {
  const variants = product.variants || [];
  return variants.find(v => v.colour_id === colour && v.size_id === size) || null;
}

export function colourGallery(product: Product, colour: number | null | undefined) {
  const gallery = product.gallery || [];
  const specific = colour != null ? gallery.filter(image => image.colour_id === colour) : [];
  const parent = gallery.filter(image => image.colour_id === null);
  return specific.length ? specific : parent.length ? parent : gallery;
}

export function sizeAfterColour(product: Product, colour: number | null, size: number | null | undefined): number | null | undefined {
  return (product.variants || []).some(v => v.colour_id === colour && v.size_id === size && v.available) ? size : undefined;
}
