import { CalendarDays, Sparkles, Star } from "lucide-react";
import { useEffect, useState } from "react";

import {
  addDays,
  formatLongDate,
  formatShortDate,
  getBannerState,
  getReopenDate,
  loadSiteSettings,
  type OpeningHours,
  type BannerSettings,
  type BannerState,
} from "@/lib/site-settings";

interface BannerCopy {
  title: string;
  text: string;
}

export const getBannerCopy = (banner: BannerSettings, hours?: OpeningHours): BannerCopy => {
  const reopen = hours ? getReopenDate(banner, hours) : addDays(banner.closedTo, 1);
  const spansYears = banner.closedFrom.slice(0, 4) !== reopen.slice(0, 4);
  const from = formatLongDate(banner.closedFrom, spansYears);
  const to = formatLongDate(banner.closedTo, spansYears);
  const reopenLabel = formatLongDate(reopen, spansYears);
  const singleDay = banner.closedFrom === banner.closedTo;
  const christmas = banner.template === "christmas";

  const closedSentence = singleDay
    ? `The studio is closed on ${from} and reopens on ${reopenLabel}.`
    : `The studio is closed from ${from} to ${to} and reopens on ${reopenLabel}.`;

  if (christmas) {
    return {
      title: "Merry Christmas & a Happy New Year!",
      text: `${closedSentence} Thank you for a wonderful year — we wish you a magical festive season.`,
    };
  }

  return {
    title: "Holiday closure",
    text: `${closedSentence} Thank you for your patience.`,
  };
};

export default function StoreClosureBanner() {
  const [banner, setBanner] = useState<BannerSettings | null>(null);
  const [state, setState] = useState<BannerState>("hidden");
  const [hours, setHours] = useState<OpeningHours | null>(null);

  useEffect(() => {
    let active = true;
    loadSiteSettings().then((settings) => {
      if (!active) return;
      setBanner(settings.banner);
      setHours(settings.hours);
      setState(getBannerState(settings.banner));
    });
    return () => {
      active = false;
    };
  }, []);

  if (!banner || state === "hidden") {
    return null;
  }

  const christmas = banner.template === "christmas";
  const copy = getBannerCopy(banner, hours ?? undefined);
  const reopen = hours ? getReopenDate(banner, hours) : addDays(banner.closedTo, 1);
  const Icon = christmas ? Star : CalendarDays;

  return (
    <section
      role="region"
      aria-label="Store closure notice"
      className={
        christmas
          ? "relative overflow-hidden border-b border-[#b8862b]/40 bg-gradient-to-r from-[#7a1f1f] via-[#9b2c2c] to-[#1f4d3a] text-white"
          : "border-b border-primary/25 bg-muted text-black"
      }
    >
      {christmas ? (
        <div
          className="pointer-events-none absolute inset-0 opacity-30"
          aria-hidden
          style={{
            backgroundImage:
              "radial-gradient(circle at 10% 30%, #fff 1px, transparent 1.5px), radial-gradient(circle at 70% 60%, #fff 1px, transparent 1.5px), radial-gradient(circle at 40% 80%, #fff 1.2px, transparent 1.7px)",
            backgroundSize: "120px 80px, 160px 100px, 90px 70px",
          }}
        />
      ) : (
        <div className="h-1 bg-primary" aria-hidden />
      )}
      <div className="container relative mx-auto flex flex-col items-center gap-4 px-4 py-4 md:flex-row md:justify-between md:gap-6 md:px-6 md:py-5">
        <div className="flex min-w-0 flex-col items-center gap-3 text-center md:flex-row md:gap-4 md:text-left">
          <div
            className={
              christmas
                ? "flex size-11 shrink-0 items-center justify-center rounded-full bg-[#f5c542] text-[#7a1f1f] shadow-[0_0_24px_rgba(245,197,66,0.6)]"
                : "flex size-10 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
            }
          >
            <Icon className="size-5" fill={christmas ? "currentColor" : "none"} aria-hidden />
          </div>
          <div className="min-w-0">
            <p className="flex items-center justify-center gap-2 font-serif text-lg leading-tight md:justify-start md:text-xl">
              {copy.title}
              {christmas && <Sparkles className="size-4 text-[#f5c542]" aria-hidden />}
            </p>
            <p className={christmas ? "mt-1 max-w-2xl text-sm leading-relaxed text-white/90" : "mt-1 max-w-xl text-sm leading-relaxed"}>
              {copy.text}
            </p>
          </div>
        </div>

        <div className="flex flex-wrap justify-center gap-2">
          <span
            className={
              christmas
                ? "rounded-full bg-white/15 px-3 py-1 text-xs font-semibold tracking-wide"
                : "rounded-full bg-background px-3 py-1 text-xs font-semibold tracking-wide"
            }
          >
            Closed from {formatShortDate(banner.closedFrom)}
          </span>
          <span
            className={
              christmas
                ? "rounded-full bg-[#f5c542] px-3 py-1 text-xs font-semibold tracking-wide text-[#7a1f1f]"
                : "rounded-full bg-primary px-3 py-1 text-xs font-semibold tracking-wide text-primary-foreground"
            }
          >
            Open {formatLongDate(reopen).split(" ")[0]} {formatShortDate(reopen)}
          </span>
        </div>
      </div>
    </section>
  );
}
