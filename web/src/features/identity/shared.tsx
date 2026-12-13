import Link from "next/link";

export type Exhibit = {
  key: string;
  kind: string;
  title: string;
  detail: string;
  serial?: string;
};
export type Certificate = {
  serial: string;
  title: string;
  name: string;
  issued_at: string;
  revoked_at?: string | null;
  status?: string;
};
export type Profile = {
  introduction: string | null;
  education: string | null;
  github: string | null;
  linkedin: string | null;
};
export function verifyUrl(serial: string) {
  return "/verify/?id=" + encodeURIComponent(serial);
}
export function Exhibits({ items }: { items: Exhibit[] }) {
  return (
    <ul className="content-stack">
      {items.map((item, i) => (
        <li key={item.key ?? i}>
          <strong>{item.title}</strong>
          <p>
            {item.kind} · {item.detail}
          </p>
          {item.serial && (
            <Link href={verifyUrl(item.serial)}>Verify certificate</Link>
          )}
        </li>
      ))}
    </ul>
  );
}
