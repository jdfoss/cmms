import axios from "axios";

const ATTEMPTS = 40;
const wait = (ms) => new Promise((done) => setTimeout(done, ms));
let sending = 0;

// The server refuses a photo while others are being processed, so a burst never
// uses every web process. Send the same form again until it is accepted. The
// last attempt leaves the marker out and gets an ordinary form error instead.
export function retryPhotos() {
  axios.interceptors.request.use((config) => {
    if (config.data instanceof FormData && !config.lastPhotoAttempt)
      config.headers.set("X-Photo-Retry", "1");
    return config;
  });
  axios.interceptors.response.use(undefined, async (error) => {
    const { response, config } = error;
    if (!config || response?.headers?.["x-photo-queue"] !== "busy") throw error;
    config.photoAttempts = (config.photoAttempts || 0) + 1;
    if (config.photoAttempts >= ATTEMPTS) {
      config.lastPhotoAttempt = true;
      config.headers.delete("X-Photo-Retry");
    }
    await wait(2000 + Math.random() * 2000);
    return axios(config);
  });
  window.addEventListener("beforeunload", (event) => {
    if (sending) event.preventDefault();
  });
}

/** Add the photo of a fault that is already saved. Returns an error or "". */
export async function sendFaultPhoto(site, id, file) {
  const data = new FormData();
  data.append("photo", file);
  sending++;
  try {
    await axios.post("/fault-photo/" + site + "/" + id, data, {
      headers: { Accept: "application/json" },
    });
    return "";
  } catch (error) {
    return (
      Object.values(error.response?.data?.errors || {})
        .flat()
        .join(" ") || "The photo could not be added."
    );
  } finally {
    sending--;
  }
}
