import { z } from 'zod';

const amount = z.union([z.number(), z.string()]).nullable().optional();
const text = z.string().nullable().optional();
export const ratingSummarySchema = z.object({
  average_rating: z.number().min(1).max(5).nullable(),
  review_count: z.number().int().nonnegative(),
  distribution: z.record(z.string(), z.number().int().nonnegative()).optional(),
  fit_breakdown: z.object({
    runs_small: z.number().int().nonnegative(),
    true_to_size: z.number().int().nonnegative(),
    runs_large: z.number().int().nonnegative(),
    total: z.number().int().nonnegative(),
  }).optional(),
});
export type RatingSummary = z.infer<typeof ratingSummarySchema>;
export const publicReviewSchema = z.object({
  review_id: z.number().int().positive(),
  rating: z.number().int().min(1).max(5),
  title: text,
  comment: z.string(),
  fit_feedback: z.enum(['runs_small', 'true_to_size', 'runs_large']).nullable().optional(),
  fit_label: text,
  verified_purchase: z.boolean(),
  author_name: z.string(),
  purchased_size: text,
  purchased_colour: text,
  admin_reply: text,
  admin_replied_at: text,
  published_at: text,
});
export type PublicReview = z.infer<typeof publicReviewSchema>;
export const variantSchema = z.object({
  variant_id: z.number().int().positive(), sku: z.string(), colour_id: z.number().nullable(), size_id: z.number().nullable(),
  colour: text, hex: text, swatch_image: text, size: text, available: z.boolean(), stock: z.number().int().nonnegative(), price: z.coerce.number().nonnegative(), mrp: z.coerce.number().nonnegative(),
});
export type ProductVariant = z.infer<typeof variantSchema>;
export const productSchema = z.object({
  product_id: z.string().min(1), product_name: z.string().min(1),
  public_id: text, style_code: text, slug: text, variant_inventory: z.boolean().optional(), effective_price: amount,
  variants: z.array(variantSchema).optional(), product_highlights: text, care_instructions: text, material_composition: text, country_of_origin: text,
  specifications: z.record(z.string(), z.string().nullable()).optional(),
  gallery: z.array(z.object({ id: z.number(), path: z.string(), colour_id: z.number().nullable(), alt: z.string().nullable(), primary: z.boolean(), order: z.number() })).optional(),
  size_chart: z.object({ name: z.string(), unit: z.enum(['cm','inches']), definitions: z.array(z.string()), measurements: z.array(z.object({ size_id: z.number(), size: text, values: z.record(z.string(), z.union([z.string(),z.number()]).nullable()) })), instructions: text }).nullable().optional(),
  description: text, health_benefit: text, category: text, category_id: text,
  sub_category: text, brand: text, brand_id: z.union([z.string(), z.number()]).nullable().optional(),
  stock: amount, size: text, weight: z.union([z.string(), z.number()]).nullable().optional(), unit: text, package_type: text,
  mrp: amount, retail: amount, wholesale: amount, special_price: amount, primary_price: text,
  primary_image: text, image_path: text, images: z.array(z.string()).optional(),
  Description_images: z.array(z.string()).nullable().optional(),
  offer_price: amount, offer: z.object({ title: text, description: text }).nullable().optional(),
  rating_summary: ratingSummarySchema.optional(),
  reviews: z.array(publicReviewSchema).optional(),
});
export type Product = z.infer<typeof productSchema>;
export const categorySchema = z.object({ id: z.string(), name: z.string(), image: text, image_url: text });
export type Category = z.infer<typeof categorySchema>;
export const brandSchema = z.object({ brand_id: z.union([z.string(), z.number()]), brand_name: z.string(), image: text });
export type Brand = z.infer<typeof brandSchema>;
export const bannerSchema = z.object({
  banner_id: z.union([z.string(), z.number()]), banner_image: text, banner_title: text,
  banner_subtitle: text, button_text: text, button_link: text,
  button_position_type: text, preset_position: text,
  button_x_position: amount, button_y_position: amount,
  button_color: text, button_text_color: text, button_font_size: text, button_shape: text,
  from_date: text, to_date: text, sort_order: amount,
});
export type Banner = z.infer<typeof bannerSchema>;
export const returnPolicySchema = z.object({
  policy_id: z.union([z.string().min(1), z.number()]),
  title: z.string().min(1),
  return_days: z.union([z.number(), z.string().regex(/^\d+$/)]).transform(Number).pipe(z.number().int().nonnegative()),
  return_type: z.enum(['refund', 'exchange', 'refund_or_exchange']),
  conditions: text,
});
export type ReturnPolicy = z.infer<typeof returnPolicySchema>;
export const deliveryChargesSchema = z.object({
  distance_enabled: z.boolean(),
  rates: z.array(z.object({
    name: z.string(),
    min_distance_km: z.string(),
    max_distance_km: z.string(),
    charge_minor: z.number().int().nonnegative(),
  })).default([]),
  state_rates: z.record(z.string(), z.number().int().nonnegative()).default({}),
});
export type DeliveryChargesInfo = z.infer<typeof deliveryChargesSchema>;
export const topSellerSchema = z.object({ product: z.object({
  product_name: z.string(), encrypted_product_id: z.string(), category_id: z.union([z.string(), z.number()]).optional(), catalog_category: text,
}).nullable() });

export const envelope = <T extends z.ZodType>(schema: T) => z.object({ status: z.literal('success'), data: z.array(schema) });
