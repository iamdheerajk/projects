import { type Certificate, verifyUrl } from "./shared";

export async function downloadCertificate(c: Certificate) {
  const [{ default: pdf }, { default: fonts }] = await Promise.all([
    import("pdfmake/build/pdfmake"),
    import("pdfmake/build/vfs_fonts"),
  ]);
  const url = new URL(verifyUrl(c.serial), window.location.origin).href;
  pdf
    .createPdf(
      {
        pageSize: "A4",
        pageOrientation: "landscape",
        pageMargins: [48, 40, 48, 32],
        info: { title: "F5 Academy certificate · " + c.title },
        content: [
          { text: "F5 Academy", fontSize: 18, color: "#166534" },
          {
            text: "Certificate of completion",
            fontSize: 32,
            margin: [0, 20, 0, 16],
          },
          { text: c.name, fontSize: 23 },
          { text: c.title, fontSize: 19, margin: [0, 8, 0, 16] },
          { text: "Issued " + c.issued_at.slice(0, 10) },
          { text: "Certificate ID " + c.serial },
          { qr: url, fit: 80, margin: [0, 18, 0, 8] },
          { text: url, link: url, color: "#166534", fontSize: 10 },
        ],
      },
      undefined,
      undefined,
      fonts,
    )
    .download("F5-Academy-" + c.serial + ".pdf");
}
