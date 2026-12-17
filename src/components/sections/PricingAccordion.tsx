import * as React from "react";

import { DEFAULT_SETTINGS, formatPrice, loadSiteSettings } from "@/lib/site-settings";
import { cn } from "@/lib/utils";

import {
  Accordion,
  AccordionContent,
  AccordionItem,
  AccordionTrigger,
} from "@/components/ui/accordion";

interface PricingAccordionProps {
  className?: string;
}

const PricingAccordion = ({ className }: PricingAccordionProps) => {
  const [openItem, setOpenItem] = React.useState<string>("");
  const [pricingCategories, setPricingCategories] = React.useState(DEFAULT_SETTINGS.pricing);

  React.useEffect(() => {
    let active = true;
    loadSiteSettings().then((settings) => {
      if (active && settings.pricing.length > 0) setPricingCategories(settings.pricing);
    });
    return () => {
      active = false;
    };
  }, []);
  const shouldScrollRef = React.useRef(false);

  React.useEffect(() => {
    if (!openItem || !shouldScrollRef.current) {
      return;
    }

    const activeItem = document.querySelector<HTMLElement>(`#pricing details[data-accordion-item="${openItem}"]`);

    if (!activeItem) {
      shouldScrollRef.current = false;
      return;
    }

    requestAnimationFrame(() => {
      activeItem.scrollIntoView({ behavior: "smooth", block: "start" });
      shouldScrollRef.current = false;
    });
  }, [openItem]);

  const handleValueChange = (value: string | null) => {
    if (!value) {
      shouldScrollRef.current = false;
      setOpenItem("");
      return;
    }

    shouldScrollRef.current = true;
    setOpenItem(value);
  };

  return (
    <section className={cn("py-20 md:py-24", className)} id="pricing">
      <div className="container mx-auto px-4">
        <div
          className="mb-8 w-full max-w-5xl min-h-[150px] rounded-[24px] border border-[rgba(78,100,235,0.12)] px-5 py-4 text-left backdrop-blur-[10px] md:min-h-[190px] md:p-6 lg:min-h-[220px] lg:px-10 lg:py-8"
          style={{
            background:
              "radial-gradient(circle at top right, rgba(167,180,241,0.18), rgba(167,180,241,0) 45%), rgba(246,248,247,0.72)",
          }}
        >
          <div className="max-w-[64ch]">
            <span className="inline-flex rounded-full border border-[#FF4A01]/25 bg-[#FF4A01]/10 px-3 py-1 text-xs font-semibold uppercase tracking-[0.2em] text-[#FF4A01]">
              PRICE GUIDE
            </span>
            <h2 className="mt-3 max-w-[22ch] text-3xl font-bold tracking-tight text-[#14161B] md:max-w-none md:text-5xl">
              Clothing Alterations
            </h2>
            <p className="mt-3 text-[#2A2F3A]">
              Clear starting prices for common alterations. Final cost confirmed at the fitting.
            </p>
            <p className="mt-2 text-xs text-[#5E6676]">All prices are “from” and may change depending on fabric and complexity.</p>
          </div>
        </div>

        <Accordion
          type="single"
          collapsible
          value={openItem}
          onValueChange={handleValueChange}
          className="space-y-4"
        >
          {pricingCategories.map((category, index) => (
            <AccordionItem
              key={category.title}
              value={`pricing-${index}`}
              data-accordion-item={`pricing-${index}`}
              className="overflow-hidden rounded-xl border border-white/30 bg-cover bg-center scroll-mt-28"
              style={{ backgroundImage: `linear-gradient(90deg, rgba(0,0,0,0.45), rgba(0,0,0,0.2)), url(${category.image})` }}
            >
              <AccordionTrigger className="px-4 text-left text-2xl text-white md:px-6">
                {category.title}
              </AccordionTrigger>
              <AccordionContent className="px-4 md:px-6">
                <div className="max-w-xl origin-top rounded-2xl bg-white/85 p-3 shadow-[0_8px_30px_rgba(0,0,0,0.12)] backdrop-blur-[2px] transition-all duration-300 ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none group-open:rounded-md group-open:bg-white/95 group-open:shadow-[0_14px_40px_rgba(0,0,0,0.2)] group-open:backdrop-blur-sm">
                  <ul className="divide-y opacity-0 -translate-y-1 transition-[opacity,transform,filter] duration-500 ease-out motion-reduce:translate-y-0 motion-reduce:transition-none group-open:opacity-100 group-open:translate-y-0">
                    {category.items.map((item, itemIndex) => (
                      <li key={`${item.name}-${itemIndex}`} className="flex items-center justify-between gap-4 py-3 text-base">
                        <span className="text-[#2A2F3A]">{item.name}</span>
                        <span className="shrink-0 font-semibold text-[rgba(255,74,1,1)]">{formatPrice(item)}</span>
                      </li>
                    ))}
                  </ul>
                </div>
              </AccordionContent>
            </AccordionItem>
          ))}
        </Accordion>
      </div>
    </section>
  );
};

export { PricingAccordion };
