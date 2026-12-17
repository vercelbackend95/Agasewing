"use client";

import { motion } from "framer-motion";
import React from "react";

import { InteractiveHoverButton } from "@/components/ui/interactive-hover-button";
import { DEFAULT_SETTINGS, loadSiteSettings, type BasePhoto, type GalleryPhoto } from "@/lib/site-settings";
import { cn } from "@/lib/utils";

type GalleryImage = { src: string; alt: string; height: string; aspect?: string };

interface Gallery25Props {
  className?: string;
}

const Gallery25 = ({ className }: Gallery25Props) => {
  const [activeImageIndex, setActiveImageIndex] = React.useState<number | null>(null);
  const touchStartXRef = React.useRef<number | null>(null);

  const [uploaded, setUploaded] = React.useState<GalleryPhoto[]>([]);
  const [basePhotos, setBasePhotos] = React.useState<BasePhoto[]>(DEFAULT_SETTINGS.galleryBase);

  React.useEffect(() => {
    let active = true;
    loadSiteSettings().then((settings) => {
      if (!active) return;
      setUploaded(settings.gallery ?? []);
      setBasePhotos(settings.galleryBase ?? DEFAULT_SETTINGS.galleryBase);
    });
    return () => {
      active = false;
    };
  }, []);

  // Built-in photos keep their column; photos added in the panel go on top, newest first (round-robin).
  const columns: GalleryImage[][] = [[], [], [], []];
  uploaded.forEach((photo, index) => {
    columns[index % 4].push({
      src: photo.src,
      alt: photo.alt || "Recent work by Sewing at Aga's",
      height: "auto",
      aspect: photo.w && photo.h ? `${photo.w} / ${photo.h}` : "3 / 4",
    });
  });
  basePhotos.forEach((photo) => {
    const col = Math.min(4, Math.max(1, photo.col || 1)) - 1;
    columns[col].push({ src: photo.src, alt: photo.alt || "Work by Sewing at Aga's", height: photo.height || "20rem" });
  });
  const [column1Images, column2Images, column3Images, column4Images] = columns;

  const allImages = [...column1Images, ...column2Images, ...column3Images, ...column4Images];

  const openLightbox = (src: string) => {
    setActiveImageIndex(allImages.findIndex((image) => image.src === src));
  };

  const closeLightbox = () => {
    setActiveImageIndex(null);
  };

  const showPreviousImage = () => {
    if (activeImageIndex === null) return;
    setActiveImageIndex((activeImageIndex - 1 + allImages.length) % allImages.length);
  };

  const showNextImage = () => {
    if (activeImageIndex === null) return;
    setActiveImageIndex((activeImageIndex + 1) % allImages.length);
  };

  const handleTouchStart = (event: React.TouchEvent<HTMLDivElement>) => {
    touchStartXRef.current = event.changedTouches[0]?.clientX ?? null;
  };

  const handleTouchEnd = (event: React.TouchEvent<HTMLDivElement>) => {
    if (touchStartXRef.current === null) return;
    const touchEndX = event.changedTouches[0]?.clientX;
    if (typeof touchEndX !== "number") return;

    const deltaX = touchEndX - touchStartXRef.current;
    const swipeThreshold = 40;

    if (Math.abs(deltaX) < swipeThreshold) return;

    if (deltaX < 0) {
      showNextImage();
      return;
    }

    showPreviousImage();
  };

  return (
    <section className={cn("py-32", className)} id="gallery">
      <div className="relative container mx-auto px-4">
        <div className="grid grid-cols-2 gap-4 md:grid-cols-4">
          <div className="grid gap-4">
            {column1Images.map((image, index) => (
              <motion.div
                initial={{
                  opacity: 0,
                  scale: 0.9,
                  y: 50,
                }}
                whileInView={{
                  opacity: 1,
                  scale: 1,
                  y: 0,
                }}
                transition={{
                  duration: 0.5,
                  delay: index * 0.1,
                }}
                key={image.src}
                className="w-full overflow-hidden rounded-2xl bg-muted"
                style={image.aspect ? { aspectRatio: image.aspect } : { height: image.height }}
              >
                <img
                  className="h-full w-full cursor-pointer rounded-2xl object-cover"
                  src={image.src}
                  alt={image.alt}
                  onClick={() => openLightbox(image.src)}
                />
              </motion.div>
            ))}
          </div>

          <div className="grid gap-4">
            {column2Images.map((image, index) => (
              <motion.div
                initial={{
                  opacity: 0,
                  scale: 0.9,
                  y: -50,
                }}
                whileInView={{
                  opacity: 1,
                  scale: 1,
                  y: 0,
                }}
                transition={{
                  duration: 0.5,
                  delay: index * 0.1,
                }}
                key={image.src}
                className="w-full overflow-hidden rounded-2xl bg-muted"
                style={image.aspect ? { aspectRatio: image.aspect } : { height: image.height }}
              >
                <img
                  className="h-full w-full cursor-pointer rounded-2xl object-cover"
                  src={image.src}
                  alt={image.alt}
                  onClick={() => openLightbox(image.src)}
                />
              </motion.div>
            ))}
          </div>

          <div className="grid gap-4">
            {column3Images.map((image, index) => (
              <motion.div
                initial={{
                  opacity: 0,
                  scale: 0.9,
                  y: 50,
                }}
                whileInView={{
                  opacity: 1,
                  scale: 1,
                  y: 0,
                }}
                transition={{
                  duration: 0.5,
                  delay: index * 0.1,
                }}
                key={image.src}
                className="w-full overflow-hidden rounded-2xl bg-muted"
                style={image.aspect ? { aspectRatio: image.aspect } : { height: image.height }}
              >
                <img
                  className="h-full w-full cursor-pointer rounded-2xl object-cover"
                  src={image.src}
                  alt={image.alt}
                  onClick={() => openLightbox(image.src)}
                />
              </motion.div>
            ))}
          </div>

          <div className="grid gap-4">
            {column4Images.map((image, index) => (
              <motion.div
                initial={{
                  opacity: 0,
                  scale: 0.9,
                  y: -50,
                }}
                whileInView={{
                  opacity: 1,
                  scale: 1,
                  y: 0,
                }}
                transition={{
                  duration: 0.5,
                  delay: index * 0.1,
                }}
                key={image.src}
                className="w-full overflow-hidden rounded-2xl bg-muted"
                style={image.aspect ? { aspectRatio: image.aspect } : { height: image.height }}
              >
                <img
                  className="h-full w-full cursor-pointer rounded-2xl object-cover"
                  src={image.src}
                  alt={image.alt}
                  onClick={() => openLightbox(image.src)}
                />
              </motion.div>
            ))}
            <div className="h-17 w-full rounded-2xl bg-muted">
              <InteractiveHoverButton
                type="button"
                onClick={() => window.open("https://wa.me/447514776088", "_blank", "noopener,noreferrer")}
                mobileActive
                className="h-full w-full rounded-2xl border-0 bg-transparent text-sm"
              >
                Message
              </InteractiveHoverButton>
            </div>
          </div>
        </div>

        {activeImageIndex !== null && (
          <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
            onClick={closeLightbox}
          >
            <div
              className="relative flex items-center gap-3"
              onClick={(event) => event.stopPropagation()}
              onTouchStart={handleTouchStart}
              onTouchEnd={handleTouchEnd}
            >
              <button
                type="button"
                aria-label="Previous image"
                className="absolute left-2 top-1/2 z-10 -translate-y-1/2 rounded-full bg-white/35 px-3 py-2 text-white md:static md:translate-y-0 md:bg-white/20"
                onClick={showPreviousImage}
              >
                ←
              </button>

              <img
                className="max-h-[90vh] max-w-[90vw] rounded-2xl object-contain"
                src={allImages[activeImageIndex].src}
                alt={allImages[activeImageIndex].alt}
              />

              <button
                type="button"
                aria-label="Next image"
                className="absolute right-2 top-1/2 z-10 -translate-y-1/2 rounded-full bg-white/35 px-3 py-2 text-white md:static md:translate-y-0 md:bg-white/20"
                onClick={showNextImage}
              >
                →
              </button>
            </div>

            <button
              type="button"
              aria-label="Close lightbox"
              className="absolute right-4 top-4 rounded-full bg-white/20 px-3 py-2 text-white"
              onClick={closeLightbox}
            >
              ✕
            </button>
          </div>
        )}
      </div>
    </section>
  );
};

export { Gallery25 };
