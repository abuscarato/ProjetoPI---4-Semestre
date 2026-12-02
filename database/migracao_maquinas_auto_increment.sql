-- Execute uma única vez no banco `sistema de monitoramento` já importado.
-- Preserva os registros existentes; o próximo ID será gerado acima do maior ID atual.
ALTER TABLE `maquinas`
    MODIFY `Id_Maquina` INT(10) NOT NULL AUTO_INCREMENT;
