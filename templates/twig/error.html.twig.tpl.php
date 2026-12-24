<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ error.description }}</title>
  </head>
  <body>
    <main>
      <h1>{{ error.description }}</h1>
      <p>
        {{ error.status == 404 ? 'We could not find the page you requested.' :
        'We could not complete your request.' }}
      </p>
      <a href="/">Return home</a>
    </main>
  </body>
</html>
