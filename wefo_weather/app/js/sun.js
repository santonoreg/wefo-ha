/* Sun position helpers for the "Sunset & sunrise" view (low-precision formulas, good to a fraction of a degree).
   Taken from WeFO's Sky Conditions code; the rest of that page is not part of this app. */
const Astro = (() => {
  const RAD = Math.PI / 180, DAY = 864e5, J1970 = 2440588, J2000 = 2451545, OBL = RAD * 23.4397;
  const toDays = (ms) => ms / DAY - 0.5 + J1970 - J2000;
  const clamp = (x, a, b) => Math.min(b, Math.max(a, x));

  /* ---- positions (same low-precision series as SunCalc) ---- */
  const ra = (l, b) => Math.atan2(Math.sin(l) * Math.cos(OBL) - Math.tan(b) * Math.sin(OBL), Math.cos(l));
  const dec = (l, b) => Math.asin(Math.sin(b) * Math.cos(OBL) + Math.cos(b) * Math.sin(OBL) * Math.sin(l));
  function sunCoords(d) {
    const M = RAD * (357.5291 + 0.98560028 * d);
    const C = RAD * (1.9148 * Math.sin(M) + 0.02 * Math.sin(2 * M) + 0.0003 * Math.sin(3 * M));
    const L = M + C + RAD * 102.9372 + Math.PI;
    return { dec: dec(L, 0), ra: ra(L, 0), dist: 149598000 };
  }
  function moonCoords(d) {
    const L = RAD * (218.316 + 13.176396 * d), M = RAD * (134.963 + 13.064993 * d), F = RAD * (93.272 + 13.22935 * d);
    const l = L + RAD * 6.289 * Math.sin(M), b = RAD * 5.128 * Math.sin(F);
    return { ra: ra(l, b), dec: dec(l, b), dist: 385001 - 20905 * Math.cos(M) };
  }
  /* azimuth in degrees clockwise from north */
  const azimuth = (H, phi, de) => ((Math.atan2(Math.sin(H), Math.cos(H) * Math.sin(phi) - Math.tan(de) * Math.cos(phi)) / RAD + 180) % 360 + 360) % 360;
  const COMPASS = { en: ['N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW'], el: ['Β', 'ΒΒΑ', 'ΒΑ', 'ΑΒΑ', 'Α', 'ΑΝΑ', 'ΝΑ', 'ΝΝΑ', 'Ν', 'ΝΝΔ', 'ΝΔ', 'ΔΝΔ', 'Δ', 'ΔΒΔ', 'ΒΔ', 'ΒΒΔ'] };
  const compass = (az) => (COMPASS[LANG] || COMPASS.en)[Math.round(az / 22.5) % 16];
  const altitude = (H, phi, de) => Math.asin(Math.sin(phi) * Math.sin(de) + Math.cos(phi) * Math.cos(de) * Math.cos(H));
  const sidereal = (d, lw) => RAD * (280.16 + 360.9856235 * d) - lw;

  /* Sun/Moon altitude (degrees), moon lit fraction (0..1) and phase (0 new .. 0.5 full .. 1) at epoch ms */
  function sky(ms, lat, lon) {
    const d = toDays(ms), lw = RAD * -lon, phi = RAD * lat;
    const s = sunCoords(d), m = moonCoords(d);
    const sunAlt = altitude(sidereal(d, lw) - s.ra, phi, s.dec) / RAD, sunAz = azimuth(sidereal(d, lw) - s.ra, phi, s.dec);
    const moonAz = azimuth(sidereal(d, lw) - m.ra, phi, m.dec);
    let h = altitude(sidereal(d, lw) - m.ra, phi, m.dec);
    h -= Math.asin(6378 / m.dist) * Math.cos(h);          // parallax: the Moon is close
    const dRa = s.ra - m.ra;
    const ph = Math.acos(Math.sin(s.dec) * Math.sin(m.dec) + Math.cos(s.dec) * Math.cos(m.dec) * Math.cos(dRa));
    const inc = Math.atan2(s.dist * Math.sin(ph), m.dist - s.dist * Math.cos(ph));
    const ang = Math.atan2(Math.cos(s.dec) * Math.sin(dRa), Math.sin(s.dec) * Math.cos(m.dec) - Math.cos(s.dec) * Math.sin(m.dec) * Math.cos(dRa));
    return { sunAlt, sunAz, moonAz, moonAlt: h / RAD, lit: (1 + Math.cos(inc)) / 2, phase: 0.5 + (0.5 * inc * (ang < 0 ? -1 : 1)) / Math.PI };
  }
  /* the Moon as seen from a place: lit fraction, age, and the screen tilt of the bright limb (direction on a zenith-up view, degrees clockwise from up) and of the disc itself */
  function moonView(ms, lat, lon) {
    const d = toDays(ms), lw = RAD * -lon, phi = RAD * lat, s = sunCoords(d), m = moonCoords(d);
    const k = sky(ms, lat, lon), H = sidereal(d, lw) - m.ra;
    const q = Math.atan2(Math.sin(H), Math.tan(phi) * Math.cos(m.dec) - Math.sin(m.dec) * Math.cos(H));
    const dRa = s.ra - m.ra;
    const chi = Math.atan2(Math.cos(s.dec) * Math.sin(dRa), Math.sin(s.dec) * Math.cos(m.dec) - Math.cos(s.dec) * Math.sin(m.dec) * Math.cos(dRa));
    return { lit: k.lit, phase: k.phase, age: k.phase * 29.530588, chi, q };
  }
  const PHASE_ICON = ['🌑', '🌒', '🌓', '🌔', '🌕', '🌖', '🌗', '🌘'];
  const phaseIdx = (p) => Math.floor(((p % 1) * 8 + 0.5) % 8);

  /* ---- first time (epoch ms) in [a,b] where a body's altitude crosses `lim` going up (dir=1) or down (dir=-1) ---- */
  function crossing(a, b, lat, lon, key, lim, dir) {
    const step = 600e3;
    let prev = sky(a, lat, lon)[key];
    for (let t0 = a + step; t0 <= b; t0 += step) {
      const cur = sky(t0, lat, lon)[key];
      if (dir > 0 ? prev < lim && cur >= lim : prev > lim && cur <= lim) return t0 - step + (step * (lim - prev)) / (cur - prev);
      prev = cur;
    }
    return null;
  }

  return { sky, crossing, compass };
})();
