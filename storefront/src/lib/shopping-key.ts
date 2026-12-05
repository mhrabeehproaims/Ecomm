export function shoppingKey(product: { product_name: string; category?: string | null; public_id?: string | null }): string {
  if (product.public_id) return product.public_id;
  // Read compatibility for pre-upgrade API responses. New resources always have public_id.
  return `${product.category || ''}\u0000${product.product_name}`;
}
