import { z } from 'zod';

const optionalText = z.string().nullable().optional();
const phone = z.string().regex(/^[+]?\d{7,15}$/, 'Use 7–15 digits, with an optional + prefix.');
const email = z.union([z.literal(''), z.email()]).optional().transform(value => value || null);
export const loginInput = z.object({ mobile: phone, password: z.string().min(1).max(128) });
export const registerInput = z.object({ first_name: z.string().trim().min(1).max(100), last_name: z.string().trim().max(100).default(''), phone, email, password: z.string().min(8).max(128) });
export const profileInput = registerInput.omit({ password: true });
const optionalCoord = (min: number, max: number) => z.preprocess(
  v => (v === '' || v === null || v === undefined ? null : Number(v)),
  z.number().min(min).max(max).nullable().optional()
);
export const addressInput = z.object({
  phone, email, address_line1: z.string().trim().min(1).max(255), address_line2: z.string().trim().max(255).default(''),
  city: z.string().trim().min(1).max(100), state: z.string().trim().min(1).max(100),
  country: z.string().trim().min(1).max(100).default('India'), postal_code: z.string().trim().min(3).max(20),
  latitude: optionalCoord(-90, 90),
  longitude: optionalCoord(-180, 180),
  location_source: z.enum(['manual', 'map_picker', 'geolocation', 'geocoded']).nullable().optional(),
  confirm_location: z.boolean().optional(),
  is_default: z.boolean().default(false),
}).refine(v => (v.latitude == null) === (v.longitude == null), { message: 'Provide both latitude and longitude.' });
const id = z.coerce.number().int().positive();
export const addressSchema = z.object({
  address_id: id, phone: z.string(), email: optionalText, address_line1: z.string(), address_line2: optionalText,
  city: z.string(), state: z.string(), country: optionalText, postal_code: z.string(),
  latitude: z.coerce.number().nullable().optional(),
  longitude: z.coerce.number().nullable().optional(),
  location_source: optionalText,
  location_confirmed_at: optionalText,
  is_default: z.union([z.boolean(), z.number()]).transform(Boolean),
});
export const customerSchema = z.object({ customer_id: id, first_name: z.string(), last_name: optionalText, phone: z.string(), email: optionalText, status: z.coerce.number(), delivery_address: z.array(addressSchema).default([]) });
export type Customer = z.infer<typeof customerSchema>;
export type Address = z.infer<typeof addressSchema>;
export const productId = z.string().min(20).max(4096);
export const quantity = z.number().int().min(1).max(99);
export const deliveryQuoteSchema = z.object({
  charge_minor: z.number().int().nonnegative(),
  distance_m: z.number().int().nonnegative(),
  distance_km: z.string(),
  method: z.string(),
  is_straight_line: z.boolean(),
  provider: z.string().optional(),
  rate_id: z.number().int().positive(),
  rate_name: z.string(),
  min_distance_km: z.string(),
  max_distance_km: z.string(),
}).nullable().optional();

export const quoteSchema = z.object({
  quote_id: z.uuid().optional(), expires_at: z.string().optional(), currency: z.literal('INR'),
  subtotal_minor: z.number().int().nonnegative(), discount_minor: z.number().int().nonnegative(), tax_minor: z.number().int().nonnegative(),
  shipping_minor: z.number().int().nonnegative(), total_minor: z.number().int().nonnegative(), tax_inclusive: z.literal(true),
  delivery_policy: z.enum(['manual_collection', 'automatic']).optional(),
  delivery: deliveryQuoteSchema,
  items: z.array(z.object({ variant_id: z.number().nullable().optional(), sku: optionalText, size: optionalText, colour: optionalText, style_code: optionalText, name: z.string(), quantity: z.number().int().positive(), unit_minor: z.number().int().nonnegative(),
    line_minor: z.number().int().nonnegative(), discount_minor: z.number().int().nonnegative(), total_minor: z.number().int().nonnegative(), tax_minor: z.number().int().nonnegative() })),
});
export type CheckoutQuote = z.infer<typeof quoteSchema>;
export const exchangeVariantOptionSchema = z.object({
  variant_id: id,
  sku: optionalText,
  colour_id: z.number().int().positive().nullable().optional(),
  colour: optionalText,
  hex: optionalText,
  swatch_image: optionalText,
  size_id: z.number().int().positive().nullable().optional(),
  size: optionalText,
  stock: z.coerce.number().int().nonnegative(),
  available: z.boolean(),
  is_same_variant: z.boolean(),
  eligible: z.boolean(),
  eligibility_status: z.string(),
  price_difference_minor: z.coerce.number().int(),
  reason: optionalText,
});
export type ExchangeVariantOption = z.infer<typeof exchangeVariantOptionSchema>;

export const returnEligibilitySchema = z.object({
  order_id: id,
  delivered_at: z.string().nullable(),
  variant_exchange_enabled: z.boolean().optional(),
  items: z.array(z.object({
    order_item_id: id,
    remaining_quantity: z.number().int().nonnegative(),
    allowed_types: z.array(z.enum(['refund', 'replacement'])),
    eligible: z.boolean(),
    deadlines: z.object({ refund: z.string().nullable(), replacement: z.string().nullable() }),
    exchange_options: z.object({
      variant_exchange_enabled: z.boolean(),
      original_variant_id: id,
      variants: z.array(exchangeVariantOptionSchema),
    }).nullable().optional(),
  })),
});
export type ReturnEligibility = z.infer<typeof returnEligibilitySchema>;
export const trackingSchema = z.object({ order_status: z.string(), tracking_number: z.string().nullable(), carrier_integration: z.null(), tracking_url: z.null(), events: z.array(z.object({ status: z.string(), changed_at: z.string() })) });
export type OrderTracking = z.infer<typeof trackingSchema>;
export const returnProgressSchema = z.object({
  status: z.string(),
  return_type: z.enum(['refund', 'replacement']),
  requested_quantity: z.coerce.number().int().nonnegative(),
  received_quantity: z.coerce.number().int().nonnegative(),
  inspection_status: z.string(),
  is_variant_exchange: z.boolean().optional(),
  exchange_status: optionalText,
  reissued_order_id: z.number().int().positive().nullable().optional(),
  replacement_variant_id: z.number().int().positive().nullable().optional(),
  replacement_sku: optionalText,
  replacement_size: optionalText,
  replacement_colour: optionalText,
  reservation_state: optionalText,
  reservation_expires_at: optionalText,
});
export const reviewEligibilitySchema = z.object({
  eligible: z.boolean(),
  reason: z.string(),
  has_review: z.boolean(),
});
export type ReviewEligibility = z.infer<typeof reviewEligibilitySchema>;
export const customerReviewSchema = z.object({
  review_id: id,
  order_item_id: id,
  rating: z.number().int().min(1).max(5),
  title: optionalText,
  comment: z.string(),
  fit_feedback: z.enum(['runs_small', 'true_to_size', 'runs_large']).nullable().optional(),
  fit_label: optionalText,
  verified_purchase: z.boolean(),
  moderation_status: z.string(),
  moderation_status_label: z.string(),
  moderation_reason: optionalText,
  admin_reply: optionalText,
  admin_replied_at: optionalText,
  purchased_size: optionalText,
  purchased_colour: optionalText,
  purchased_sku: optionalText,
  published_at: optionalText,
  created_at: optionalText,
  updated_at: optionalText,
  editable: z.boolean().optional(),
});
export type CustomerReview = z.infer<typeof customerReviewSchema>;
export const orderItemSchema = z.object({ order_item_id: id, product_id: productId, product_name: z.string(), variant_id: z.number().nullable().optional(), sku: optionalText, size: optionalText, colour: optionalText, style_code: optionalText, quantity: z.coerce.number().int().positive(), price: z.coerce.number().nonnegative(), total: z.coerce.number().nonnegative(), is_returned: z.boolean(), return_status: optionalText, primary_image: optionalText, return_progress: returnProgressSchema.nullable().optional(), review_eligibility: reviewEligibilitySchema.optional(), review: customerReviewSchema.nullable().optional() });
export type OrderItem = z.infer<typeof orderItemSchema>;
export const orderSchema = z.object({ order_id: id, total_amount: z.coerce.number().nonnegative(), discount: z.coerce.number().nonnegative(), total_tax_amount: z.coerce.number().nullable(), delivery_charge: z.coerce.number().nonnegative().nullable().optional(), delivery_method: optionalText, status: z.string(), payment_method: optionalText, payment_status: optionalText, paid_at: optionalText, invoice: z.string().default(''), items: z.array(orderItemSchema),
  checkout_state: z.string().nullable().optional(), reservation_expires_at: z.string().nullable().optional(), quote: quoteSchema.nullable().optional(), address_snapshot: addressSchema.omit({ is_default: true }).nullable().optional() });
export type Order = z.infer<typeof orderSchema>;
export type CartItem = { id: number; productId: string; publicId?: string | null; variantId?: number | null; sku?: string | null; size?: string | null; colour?: string | null; name: string; quantity: number; stock: number; price: number | null; image: string | null };
