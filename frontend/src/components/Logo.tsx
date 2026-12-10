import React from 'react';
import logoUrl from '../assets/logo.png';

interface LogoProps {
  /** ارتفاع لوگو به پیکسل (عرض به‌صورت خودکار و متناسب محاسبه می‌شود). */
  size?: number;
  /** متن کوچک کنار لوگو؛ اگر خالی باشد فقط نشان نمایش داده می‌شود. */
  tagline?: React.ReactNode;
  withText?: boolean;
  tone?: 'auto' | 'light' | 'dark';
  className?: string;
}

/**
 * نشان (لوگو) اصلی سامانه — همان تصویر قبلی سایت.
 * نسبت عرض به ارتفاع تصویر 400×488 است، پس عرض = height × 0.8197.
 */
export const Logo: React.FC<LogoProps> = ({ size = 40, tagline, withText = true, className = '' }) => {
  const width = Math.round(size * 0.819672131147541);

  return (
    <div className={`inline-flex items-center ${className}`} style={{ height: size }}>
      <img
        src={logoUrl}
        alt="مــاس"
        draggable={false}
        className="select-none shrink-0"
        style={{ height: size, width, objectFit: 'contain' }}
      />
      {withText && tagline ? (
        <span className="ms-2 hidden sm:block text-[10px] font-bold text-gray-500 dark:text-slate-400 whitespace-nowrap">
          {tagline}
        </span>
      ) : null}
    </div>
  );
};
