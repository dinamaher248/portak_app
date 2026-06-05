const express = require('express');
const path = require('path');
const fs = require('fs');
const app = express();

const PORT = process.env.WEB_PORT || 5000;
const WEB_BUILD = path.join(__dirname, 'build', 'web');

app.use(express.static(WEB_BUILD));

app.use((_req, res) => {
  const index = path.join(WEB_BUILD, 'index.html');
  if (fs.existsSync(index)) {
    res.sendFile(index);
  } else {
    res.status(404).send('Flutter web build not found. Run: flutter build web');
  }
});

app.listen(PORT, '0.0.0.0', () => {
  console.log(`[Web] Portak Flutter app served on port ${PORT}`);
});
