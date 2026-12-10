import React from 'react';
import { Modal } from './Modal';
import { t } from '../i18n';

interface OvertimeModalProps {
  isOpen: boolean;
  speakerName: string;
  onContinue: () => void;
  onFinish: () => void;
  isRecording: boolean;
}

export const OvertimeModal: React.FC<OvertimeModalProps> = ({
  isOpen,
  speakerName,
  onContinue,
  onFinish,
  isRecording
}) => {
  return (
    <Modal isOpen={isOpen} onClose={() => {}} title={t("اعلان اتمام زمان سخنرانی")} maxWidth="max-w-md">
      <div className="text-center space-y-4">
        <div className="w-16 h-16 bg-amber-100 text-amber-600 rounded-full flex items-center justify-center mx-auto text-2xl font-bold animate-pulse">
          ⏱
        </div>
        <div>
          <h4 className="text-xl font-bold text-gray-900">{t("زمان مجاز")}
            {speakerName ? `«${speakerName}»` : t("سخنران جاری")}{t("به پایان رسید!")}
          </h4>
          <p className="text-sm text-gray-500 mt-2">{t("تایمر متوقف شد.")}
            {isRecording && t("ضبط صدا نیز موقتاً متوقف شده است.")}{t("برای ادامه سخنرانی دکمهٔ «ادامه سخنرانی» را بزنید تا زمان اضافه محاسبه شود، یا «اتمام سخنرانی» را انتخاب کنید تا سخنرانی پایان یافته و فایل ضبط ذخیره شود.")}

          </p>
        </div>

        <div className="pt-4 flex flex-col sm:flex-row gap-3 justify-center">
          <button
            onClick={onContinue}
            className="flex-1 px-5 py-3 bg-amber-600 hover:bg-amber-700 text-white font-bold rounded-xl shadow-lg shadow-amber-600/20 transition-all hover:-translate-y-0.5"
          >{t("ادامه سخنرانی (+ زمان اضافه)")}

          </button>
          <button
            onClick={onFinish}
            className="flex-1 px-5 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-lg shadow-blue-600/20 transition-all hover:-translate-y-0.5"
          >{t("اتمام سخنرانی")}
            {isRecording && t("و ذخیره ضبط")}
          </button>
        </div>
      </div>
    </Modal>);

};