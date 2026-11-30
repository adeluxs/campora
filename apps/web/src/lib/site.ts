/**
 * Operator and contact details used by the legal pages. Fill these in before launch (env vars override).
 * The policies are a solid starting draft, not legal advice — have a Nigerian lawyer review them.
 */
export const site = {
  name: "Campora",
  operator: process.env.NEXT_PUBLIC_OPERATOR_NAME ?? "Swiftmynd Technologies Ltd",
  address: process.env.NEXT_PUBLIC_OPERATOR_ADDRESS ?? "Lagos, Nigeria",
  supportEmail: process.env.NEXT_PUBLIC_SUPPORT_EMAIL ?? "support@campora.app",
  privacyEmail: process.env.NEXT_PUBLIC_PRIVACY_EMAIL ?? "privacy@campora.app",
  safetyEmail: process.env.NEXT_PUBLIC_SAFETY_EMAIL ?? "safety@campora.app",
  minAge: Number(process.env.NEXT_PUBLIC_MIN_AGE ?? 18),
  lastUpdated: "28 November 2026",
};
