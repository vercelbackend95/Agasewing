import defaults from "@/data/site-settings.json";

/**
 * Site settings (closure banner, opening hours + price list).
 *
 * The defaults live in src/data/site-settings.json and are baked into the build.
 * The admin panel (/panel) saves newer settings on the server; the site fetches
 * them at runtime from SETTINGS_URL, so saving in the panel is live immediately
 * without rebuilding the site.
 */

export type BannerTemplate = "christmas" | "holiday";

export interface BannerSettings {
  enabled: boolean;
  template: BannerTemplate;
  /** First closed day, YYYY-MM-DD */
  closedFrom: string;
  /** Last closed day, YYYY-MM-DD */
  closedTo: string;
}

export interface PriceItem {
  name: string;
  price: number;
  from: boolean;
}

export interface PricingCategory {
  title: string;
  image: string;
  items: PriceItem[];
}

export type DayKey = "monday" | "tuesday" | "wednesday" | "thursday" | "friday" | "saturday" | "sunday";

export interface DayHours {
  closed: boolean;
  /** HH:MM, UK time */
  open: string;
  /** HH:MM, UK time */
  close: string;
}

export type OpeningHours = Record<DayKey, DayHours>;

export interface GalleryPhoto {
  src: string;
  alt: string;
  w: number;
  h: number;
}

/** Photos that came with the website (can be removed or re-described in the panel) */
export interface BasePhoto {
  src: string;
  alt: string;
  /** CSS height of the tile, e.g. "23rem" */
  height: string;
  /** Column 1–4 on desktop */
  col: number;
}

export interface SiteSettings {
  banner: BannerSettings;
  hours: OpeningHours;
  pricing: PricingCategory[];
  /** Photos added in the panel, newest first */
  gallery: GalleryPhoto[];
  galleryBase: BasePhoto[];
}

export const DEFAULT_SETTINGS = defaults as SiteSettings;

export const SETTINGS_URL = "/panel/api/settings.php";

let pending: Promise<SiteSettings> | null = null;

const isValid = (value: unknown): value is SiteSettings => {
  const v = value as SiteSettings;
  return !!v && typeof v === "object" && !!v.banner && Array.isArray(v.pricing);
};

const TIME_RE = /^([01]\d|2[0-3]):[0-5]\d$/;

const isValidHours = (value: unknown): value is OpeningHours => {
  const v = value as OpeningHours;
  return (
    !!v &&
    typeof v === "object" &&
    WEEK_DAYS.every(({ key }) => {
      const day = v[key];
      return !!day && typeof day.closed === "boolean" && TIME_RE.test(day.open) && TIME_RE.test(day.close);
    })
  );
};

const normalize = (data: SiteSettings): SiteSettings => ({
  ...data,
  hours: isValidHours(data.hours) ? data.hours : DEFAULT_SETTINGS.hours,
  gallery: Array.isArray(data.gallery)
    ? data.gallery.filter((g) => g && typeof g.src === "string" && g.src.startsWith("/uploads/"))
    : [],
  galleryBase: Array.isArray(data.galleryBase)
    ? data.galleryBase.filter((g) => g && typeof g.src === "string" && g.src.startsWith("/pictures/"))
    : DEFAULT_SETTINGS.galleryBase,
});

/** Fetch the live settings once per page load; falls back to the built-in defaults. */
export const loadSiteSettings = (): Promise<SiteSettings> => {
  if (!pending) {
    pending = fetch(SETTINGS_URL, { cache: "no-store" })
      .then((response) => (response.ok ? response.json() : null))
      .then((data) => (isValid(data) ? normalize(data) : DEFAULT_SETTINGS))
      .catch(() => DEFAULT_SETTINGS);
  }
  return pending;
};

export const formatPrice = (item: Pick<PriceItem, "price" | "from">) => {
  const amount = Number.isInteger(item.price) ? String(item.price) : item.price.toFixed(2);
  return `${item.from ? "from " : ""}£${amount}`;
};

/* ---------- dates (always evaluated in UK time) ---------- */

const LONDON_TIME_ZONE = "Europe/London";

export const getLondonDateString = (now: Date = new Date()) => {
  const parts = new Intl.DateTimeFormat("en-CA", {
    timeZone: LONDON_TIME_ZONE,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).formatToParts(now);

  const year = parts.find((part) => part.type === "year")?.value ?? "1970";
  const month = parts.find((part) => part.type === "month")?.value ?? "01";
  const day = parts.find((part) => part.type === "day")?.value ?? "01";

  return `${year}-${month}-${day}`;
};

const toUtcDate = (isoDate: string) => {
  const [y, m, d] = isoDate.split("-").map(Number);
  return new Date(Date.UTC(y, (m || 1) - 1, d || 1));
};

export const addDays = (isoDate: string, days: number) => {
  const date = toUtcDate(isoDate);
  date.setUTCDate(date.getUTCDate() + days);
  return date.toISOString().slice(0, 10);
};

export const formatLongDate = (isoDate: string, withYear = false) =>
  new Intl.DateTimeFormat("en-GB", {
    timeZone: "UTC",
    weekday: "long",
    day: "numeric",
    month: "long",
    ...(withYear ? { year: "numeric" } : {}),
  }).format(toUtcDate(isoDate));

export const formatShortDate = (isoDate: string) =>
  new Intl.DateTimeFormat("en-GB", { timeZone: "UTC", day: "numeric", month: "short" }).format(
    toUtcDate(isoDate),
  );

export type BannerState = "hidden" | "upcoming" | "closed";

/**
 * The banner shows from the moment it is enabled until the last closed day (inclusive).
 * On the reopening day (UK time) it disappears by itself.
 */
export const getBannerState = (banner: BannerSettings, now: Date = new Date()): BannerState => {
  if (!banner.enabled || !banner.closedFrom || !banner.closedTo) return "hidden";
  const today = getLondonDateString(now);
  if (today > banner.closedTo) return "hidden";
  if (today >= banner.closedFrom) return "closed";
  return "upcoming";
};

/* ---------- opening hours ---------- */

/** Monday-first week, with the JS weekday index (Sunday = 0). */
export const WEEK_DAYS: { key: DayKey; index: number; label: string; short: string }[] = [
  { key: "monday", index: 1, label: "Monday", short: "Mon" },
  { key: "tuesday", index: 2, label: "Tuesday", short: "Tue" },
  { key: "wednesday", index: 3, label: "Wednesday", short: "Wed" },
  { key: "thursday", index: 4, label: "Thursday", short: "Thu" },
  { key: "friday", index: 5, label: "Friday", short: "Fri" },
  { key: "saturday", index: 6, label: "Saturday", short: "Sat" },
  { key: "sunday", index: 0, label: "Sunday", short: "Sun" },
];

const DAY_BY_INDEX: DayKey[] = ["sunday", "monday", "tuesday", "wednesday", "thursday", "friday", "saturday"];

/** Opening hours for a JS weekday index (Sunday = 0), or null when closed that day. */
export const getDayHours = (hours: OpeningHours, dayIndex: number) => {
  const day = hours[DAY_BY_INDEX[((dayIndex % 7) + 7) % 7]];
  if (!day || day.closed) return null;
  return { open: toMinutes(day.open), close: toMinutes(day.close), openLabel: day.open, closeLabel: day.close };
};

export const toMinutes = (time: string) => {
  const [h, m] = time.split(":").map(Number);
  return (h || 0) * 60 + (m || 0);
};

/** "09:00" → "9am", "17:30" → "5:30pm" */
export const formatTime = (time: string) => {
  const [h, m] = time.split(":").map(Number);
  const period = h >= 12 ? "pm" : "am";
  const twelve = h % 12 || 12;
  return m ? `${twelve}:${String(m).padStart(2, "0")}${period}` : `${twelve}${period}`;
};

/** "09:00" → "9", "17:30" → "5:30" (compact, for short summaries) */
const formatTimeCompact = (time: string) => formatTime(time).replace(/[ap]m$/, "");

export const formatDayHours = (day: DayHours) =>
  day.closed ? "Closed" : `${formatTime(day.open)} – ${formatTime(day.close)}`;

const joinList = (items: string[]) =>
  items.length <= 1 ? items.join("") : `${items.slice(0, -1).join(", ")} & ${items[items.length - 1]}`;

/**
 * Short summary for the site copy, e.g.
 * { open: "Mon–Wed 9–5 • Fri 9–5 • Sat 9–2", closed: "Thu & Sun" }
 */
export const summarizeHours = (hours: OpeningHours) => {
  const groups: { from: string; to: string; text: string }[] = [];
  let previousKey: string | null = null;

  for (const { key, short } of WEEK_DAYS) {
    const day = hours[key];
    if (!day || day.closed) {
      previousKey = null;
      continue;
    }
    const text = `${formatTimeCompact(day.open)}–${formatTimeCompact(day.close)}`;
    const last = groups[groups.length - 1];
    if (last && previousKey === text) {
      last.to = short;
    } else {
      groups.push({ from: short, to: short, text });
    }
    previousKey = text;
  }

  const closedDays = WEEK_DAYS.filter(({ key }) => !hours[key] || hours[key].closed).map(({ short }) => short);

  return {
    open: groups.map((g) => `${g.from === g.to ? g.from : `${g.from}–${g.to}`} ${g.text}`).join(" • "),
    closed: joinList(closedDays),
  };
};

/* ---------- live opening status (weekly hours + closure banner) ---------- */

/** Weekday index (Sunday = 0) of a YYYY-MM-DD date. */
export const dayIndexOf = (isoDate: string) => toUtcDate(isoDate).getUTCDay();

/** True when the banner closes the shop on that date (whether or not the banner is showing yet). */
export const isClosureDay = (banner: BannerSettings | null | undefined, isoDate: string) =>
  !!banner &&
  banner.enabled &&
  !!banner.closedFrom &&
  !!banner.closedTo &&
  isoDate >= banner.closedFrom &&
  isoDate <= banner.closedTo;

/** The banner's closure, if it is enabled and not over yet (UK time). */
export const getActiveClosure = (banner: BannerSettings | null | undefined, now: Date = new Date()) =>
  banner && getBannerState(banner, now) !== "hidden" ? banner : null;

/** Current UK date, weekday and minutes since midnight. */
export const getLondonClock = (now: Date = new Date()) => {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: LONDON_TIME_ZONE,
    hour: "2-digit",
    minute: "2-digit",
    hourCycle: "h23",
  }).formatToParts(now);
  const hour = Number(parts.find((part) => part.type === "hour")?.value ?? 0) % 24;
  const minute = Number(parts.find((part) => part.type === "minute")?.value ?? 0);
  const today = getLondonDateString(now);
  return { today, day: dayIndexOf(today), minutes: hour * 60 + minute };
};

export interface NextOpening {
  /** YYYY-MM-DD */
  date: string;
  /** days from today (0 = later today) */
  offset: number;
  openLabel: string;
  closeLabel: string;
}

/** Hours that really apply on a date: null when closed by the weekly hours or by the closure banner. */
export const getHoursOn = (hours: OpeningHours, banner: BannerSettings | null | undefined, isoDate: string) =>
  isClosureDay(banner, isoDate) ? null : getDayHours(hours, dayIndexOf(isoDate));

/** First opening at or after `fromDate` (after the current time when fromDate is today). */
export const getNextOpening = (
  hours: OpeningHours,
  banner: BannerSettings | null | undefined,
  now: Date = new Date(),
  fromDate?: string,
): NextOpening | null => {
  const clock = getLondonClock(now);
  const start = fromDate && fromDate > clock.today ? fromDate : clock.today;
  for (let i = 0; i <= 400; i += 1) {
    const date = addDays(start, i);
    const day = getHoursOn(hours, banner, date);
    if (!day) continue;
    if (date === clock.today && clock.minutes >= day.open) continue;
    const offset = Math.round((toUtcDate(date).getTime() - toUtcDate(clock.today).getTime()) / 86400000);
    return { date, offset, openLabel: day.openLabel, closeLabel: day.closeLabel };
  }
  return null;
};

/** The day the shop reopens after the closure (first real opening day after closedTo). */
export const getReopenDate = (banner: BannerSettings, hours: OpeningHours) => {
  const after = addDays(banner.closedTo, 1);
  for (let i = 0; i < 14; i += 1) {
    const date = addDays(after, i);
    if (getDayHours(hours, dayIndexOf(date))) return date;
  }
  return after;
};

export interface OpeningStatus {
  isOpen: boolean;
  /** Short line for the status pill */
  short: string;
  /** Longer line for the opening-times panel */
  long: string;
  /** Closure that is on now or coming up, if any */
  closure: BannerSettings | null;
  closureNow: boolean;
}

export const closureName = (banner: BannerSettings) =>
  banner.template === "christmas" ? "Christmas" : "holiday";

const describeNext = (next: NextOpening) => {
  const time = formatTime(next.openLabel);
  if (next.offset === 0) return `opens at ${time}`;
  if (next.offset === 1) return `opens tomorrow at ${time}`;
  const weekday = formatLongDate(next.date).split(" ")[0];
  if (next.offset < 7) return `opens ${weekday} at ${time}`;
  return `reopens ${weekday} ${formatShortDate(next.date)}`;
};

const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

/** Everything the site says about "open now" in one place, so all sections agree. */
export const getOpeningStatus = (
  hours: OpeningHours,
  banner: BannerSettings | null | undefined,
  now: Date = new Date(),
): OpeningStatus => {
  const clock = getLondonClock(now);
  const closure = getActiveClosure(banner, now);
  const closureNow = !!closure && isClosureDay(closure, clock.today);
  const next = getNextOpening(hours, banner, now);

  if (closureNow && closure) {
    const reopen = getReopenDate(closure, hours);
    const label = `${formatLongDate(reopen).split(" ")[0]} ${formatShortDate(reopen)}`;
    return {
      isOpen: false,
      short: `Closed for ${closureName(closure)} • Reopens ${label}`,
      long: `Closed for ${closureName(closure)} until ${formatShortDate(closure.closedTo)} — reopens ${formatLongDate(reopen)}`,
      closure,
      closureNow,
    };
  }

  const today = getHoursOn(hours, banner, clock.today);
  // (the opening-times panel shows the coming closure on its own line)
  const soon = "";

  if (today && clock.minutes >= today.open && clock.minutes < today.close) {
    return {
      isOpen: true,
      short: `Open now • Closes at ${formatTime(today.closeLabel)}`,
      long: `Open now — closes ${formatTime(today.closeLabel)}.${soon}`,
      closure,
      closureNow,
    };
  }

  const nextText = next ? describeNext(next) : "";
  return {
    isOpen: false,
    short: next ? `Closed • ${capitalize(nextText)}` : "Closed",
    long: `${next ? `Closed now — ${nextText}.` : "Closed now."}${soon}`,
    closure,
    closureNow,
  };
};
