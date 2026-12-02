# onlinebiz.sk – jednostránkový web

Súbory webu onlinebiz.sk (Online.biz). Web beží na Webglobe v priečinku `onlinebiz.sk/public_html`.

## Ako sa zmeny dostanú na web
1. Zmena sa zapíše sem do priečinka `onlinebiz/` (vetva `main`).
2. Zavolá sa stránka `onlinebiz.sk/aktualizuj.php?k=…` (tajný kľúč), ktorá stiahne súbory `index.html`, `dakujeme.html` a `odoslat.php` z GitHubu.
3. Pred prepísaním sa pôvodný súbor uloží do `onlinebiz.sk/zalohy-web/<dátum>/`.
