# The Broadcast recorder: Chromium (from Playwright's image), a virtual screen (Xvfb) and ffmpeg.
# The script itself is mounted from the deployed code (app/recorder), so code changes need no rebuild.
FROM mcr.microsoft.com/playwright:v1.65.1-noble
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg xvfb && rm -rf /var/lib/apt/lists/*
WORKDIR /rec
RUN npm init -y >/dev/null && npm install --omit=dev playwright@1.65.1 && chmod -R a+rX /rec
CMD ["node", "/rec/src/record.mjs", "--loop"]
