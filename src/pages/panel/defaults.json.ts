import type { APIRoute } from "astro";

import { DEFAULT_SETTINGS } from "@/lib/site-settings";

// Built to dist/panel/defaults.json: the admin panel's starting point before its first save.
export const GET: APIRoute = () =>
  new Response(JSON.stringify(DEFAULT_SETTINGS, null, 2), {
    headers: { "Content-Type": "application/json" },
  });
