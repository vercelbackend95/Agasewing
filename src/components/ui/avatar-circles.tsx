interface Avatar {
  imageUrl: string;
  profileUrl: string;
  name?: string;
}

interface AvatarCirclesProps {
  numPeople?: number;
  avatarUrls: Avatar[];
}

const AvatarCircles = ({ numPeople, avatarUrls }: AvatarCirclesProps) => {
  return (
    <div className="flex items-center">
      <div className="flex -space-x-4">
        {avatarUrls.map(({ imageUrl, profileUrl, name }, index) => (
          <span key={`${profileUrl}-${index}`} className="inline-block" title={name}>
            <img
              src={imageUrl}
              alt={name ? `${name}, Google reviewer` : "Google reviewer"}
              width={40}
              height={40}
              className="size-10 rounded-full border-2 border-white bg-white/80 object-cover"
              loading="lazy"
              referrerPolicy="no-referrer"
              onError={(event) => {
                event.currentTarget.parentElement?.style.setProperty("display", "none");
              }}
            />
          </span>
        ))}
      </div>
      {typeof numPeople === "number" && numPeople > 0 ? (
        <span className="ml-3 text-sm font-medium text-white/90">+{numPeople}</span>
      ) : null}
    </div>
  );
};

export { AvatarCircles };
