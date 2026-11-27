import type { Metadata } from "next";
import "./globals.css";

export const metadata: Metadata = {
  title: "Campora — Where campus comes alive",
  description:
    "Discover campus culture, student creativity and emerging creators across Africa.",
};

export default function RootLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en">
      <body>{children}</body>
    </html>
  );
}
