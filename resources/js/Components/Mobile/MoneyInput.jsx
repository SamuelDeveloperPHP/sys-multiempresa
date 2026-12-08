// resources/js/Components/Mobile/MoneyInput.jsx
// -----------------------------------------------------------------------------
// Input com máscara de moeda BRL (R$). Digitação é tratada como centavos:
// digite "699" → "R$ 6,99". Valor sempre tem 2 casas decimais.
//
// Uso:
//   const [valor, setValor] = useState('');
//   <MoneyInput value={valor} onChange={setValor} placeholder="R$ 0,00" />
//
// Para obter o valor numérico (Number JS), use currencyToNumber(valor).
// -----------------------------------------------------------------------------

import { useId } from 'react';
import { brlMask } from '@/utils/numberInput';
import { estiloCampoNumerico } from './Patio';

export default function MoneyInput({
    value = '',
    onChange,
    placeholder = 'R$ 0,00',
    className = '',
    disabled = false,
    error = null,
    label = null,
    required = false,
    autoFocus = false,
    inputMode = 'numeric',
    variant = 'padrao', // 'patio' nas telas já no visual Pátio
    id,
    ...rest
}) {
    const idAutomatico = useId();
    const inputId = id || idAutomatico;
    const e = estiloCampoNumerico({ variante: variant, erro: !!error, desabilitado: disabled, sufixo: false });

    const handleChange = (ev) => {
        const masked = brlMask(ev.target.value);
        onChange?.(masked);
    };

    return (
        <div className="w-full">
            {label && (
                <label htmlFor={inputId} className={e.rotulo}>
                    {label}
                    {required && <span className={e.obrigatorio}>*</span>}
                </label>
            )}
            <div className="relative">
                <input
                    id={inputId}
                    type="text"
                    inputMode={inputMode}
                    value={value}
                    onChange={handleChange}
                    placeholder={placeholder}
                    disabled={disabled}
                    autoFocus={autoFocus}
                    aria-invalid={error ? true : undefined}
                    className={`${e.entrada} ${className}`}
                    {...rest}
                />
            </div>
            {error && <p className={e.erro}>{error}</p>}
        </div>
    );
}
