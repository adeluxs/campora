import type { Metadata, Viewport } from "next";
import { Nav } from "@/components/Nav";
import { currentUser } from "@/lib/api";
import "./globals.css";

export const metadata: Metadata = {
  title: { default: "Campora — Where campus comes alive", template: "%s · Campora" },
  description: "Discover campus culture, student creativity and emerging creators across Africa.",
  metadataBase: new URL(process.env.NEXT_PUBLIC_SITE_URL ?? "http://localhost:3000"),
  openGraph: { siteName: "Campora", type: "website" },
};

export const viewport: Viewport = { themeColor: "#100d19", width: "device-width", initialScale: 1, viewportFit: "cover" };

export default async function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  const me = await currentUser();
  return (
    <html lang="en">
      <body>
        <div className="app">
          <Nav me={me} />
          <main className="content">{children}</main>
        </div>
      </body>
    </html>
  );
}
