const STRINGS = {
  ar: {
    total: 'المجموع', remaining: 'المتبقي من الميزانية', over: 'تجاوز الميزانية بـ', walk: 'تجوّل', orbit: 'منظر علوي', save: 'حفظ',
    saved: 'تم حفظ التصميم', rotate: 'تدوير', replace: 'استبدال', delete: 'حذف', loading: 'تحميل الغرفة...', add: 'إضافة قطعة',
    replaceTitle: 'استبدال بـ', addTitle: 'إضافة قطعة أثاث', allStores: 'كل المتاجر', empty: 'لا توجد منتجات',
    hintDrag: 'اسحب القطعة لتحريكها', hintWalk: 'استعمل العصا للتحرك واسحب الشاشة للنظر', noSpace: 'لا يوجد مكان كافٍ لهذه القطعة',
    outside_room: 'القطعة تخرج من الغرفة', overlaps: 'القطعة تتداخل مع قطعة أخرى', blocks_door: 'القطعة تسد الباب', blocks_window: 'القطعة أعلى من حافة النافذة',
    error: 'حدث خطأ، حاول مرة أخرى', cm: 'سم', currency: 'دج', undone: 'تم التراجع', undo: 'تراجع', redo: 'إعادة', prices: 'الأسعار',
  },
  fr: {
    total: 'Total', remaining: 'Reste du budget', over: 'Budget dépassé de', walk: 'Visiter', orbit: 'Vue de dessus', save: 'Enregistrer',
    saved: 'Design enregistré', rotate: 'Tourner', replace: 'Remplacer', delete: 'Supprimer', loading: 'Chargement de la pièce...', add: 'Ajouter',
    replaceTitle: 'Remplacer par', addTitle: 'Ajouter un meuble', allStores: 'Tous les magasins', empty: 'Aucun produit',
    hintDrag: 'Faites glisser le meuble pour le déplacer', hintWalk: 'Joystick pour avancer, glissez pour regarder', noSpace: 'Pas assez de place pour ce meuble',
    outside_room: 'Le meuble sort de la pièce', overlaps: 'Le meuble chevauche un autre meuble', blocks_door: 'Le meuble bloque la porte', blocks_window: 'Le meuble dépasse le rebord de la fenêtre',
    error: 'Une erreur est survenue, réessayez', cm: 'cm', currency: 'DZD', undone: 'Annulé', undo: 'Annuler', redo: 'Rétablir', prices: 'Prix',
  },
  en: {
    total: 'Total', remaining: 'Budget left', over: 'Over budget by', walk: 'Walk', orbit: 'Top view', save: 'Save',
    saved: 'Design saved', rotate: 'Rotate', replace: 'Replace', delete: 'Delete', loading: 'Loading the room...', add: 'Add',
    replaceTitle: 'Replace with', addTitle: 'Add furniture', allStores: 'All stores', empty: 'No products',
    hintDrag: 'Drag the furniture to move it', hintWalk: 'Use the joystick to move, drag to look around', noSpace: 'Not enough space for this item',
    outside_room: 'The furniture goes outside the room', overlaps: 'The furniture overlaps another one', blocks_door: 'The furniture blocks the door', blocks_window: 'The furniture is taller than the window sill',
    error: 'Something went wrong, please try again', cm: 'cm', currency: 'DZD', undone: 'Undone', undo: 'Undo', redo: 'Redo', prices: 'Prices',
  },
};

let lang = 'ar';

export function setLang(l) {
  lang = STRINGS[l] ? l : 'ar';
  document.documentElement.lang = lang;
  document.documentElement.dir = lang === 'ar' ? 'rtl' : 'ltr';
  document.querySelectorAll('[data-i18n]').forEach((el) => { el.textContent = t(el.dataset.i18n); });
}

export const t = (key) => STRINGS[lang][key] ?? STRINGS.en[key] ?? key;
export const getLang = () => lang;

/** Number only, e.g. "110 000" (price tags). */
export function amount(v) {
  return String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, '\u202f');
}

/** "258 000 دج", same format as the app. */
export function money(v) {
  return `${amount(v)} ${t('currency')}`;
}
