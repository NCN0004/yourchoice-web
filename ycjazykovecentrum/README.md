# ycjazykovecentrum.sk – jednostránkový web

Súbory webu Your Choice – jazykové centrum. Web beží na Webglobe v priečinku `ycjazykovecentrum.sk/public_html`.

## Ako sa zmeny dostanú na web
1. Zmena sa zapíše sem do priečinka `ycjazykovecentrum/` (vetva `main`).
2. Zavolá sa stránka `ycjazykovecentrum.sk/aktualizuj.php?k=…` (tajný kľúč), ktorá stiahne súbory z GitHubu.
3. Pred prepísaním sa pôvodný súbor uloží do `ycjazykovecentrum.sk/zalohy-web/<dátum>/`.
